
<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();
require_once __DIR__ . '/../config/database.php';


// Use Kuala Lumpur as the initial fallback, without claiming it is the user's location.
$city = 'Kuala Lumpur';
$latitude = 3.1390;
$longitude = 101.6869;
$isCustomLocation = false;
$locationWarning = '';

// A search selection or consented browser geolocation supplies coordinates.
// Never trust URL coordinates without checking type and geographic range.
$hasLocationParameters = array_key_exists('lat', $_GET) || array_key_exists('lon', $_GET);
if ($hasLocationParameters) {
    $latInput = $_GET['lat'] ?? null;
    $lonInput = $_GET['lon'] ?? null;

    $newLat = is_string($latInput) ? filter_var($latInput, FILTER_VALIDATE_FLOAT) : false;
    $newLon = is_string($lonInput) ? filter_var($lonInput, FILTER_VALIDATE_FLOAT) : false;

    if ($newLat !== false && $newLon !== false &&
        is_finite($newLat) && is_finite($newLon) &&
        $newLat >= -90 && $newLat <= 90 &&
        $newLon >= -180 && $newLon <= 180) {
        $latitude = $newLat;
        $longitude = $newLon;
        $isCustomLocation = true;

        // The label is display-only; the weather API always uses the coordinates.
        $placeInput = $_GET['place'] ?? '';
        if (is_string($placeInput)) {
            $place = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $placeInput));
            if ($place !== '' && strlen($place) <= 180) {
                $city = $place;
            } else {
                $city = 'Selected location';
            }
        } else {
            $city = 'Selected location';
        }
    } else {
        $locationWarning = 'Invalid location coordinates. Showing Kuala Lumpur instead.';
    }
}

// Weather information to request
$params = [
    'latitude' => $latitude,
    'longitude' => $longitude,
    'current' => 'temperature_2m,relative_humidity_2m,apparent_temperature,precipitation,weather_code,wind_speed_10m,is_day',
    'hourly' => 'temperature_2m',
    'daily' => 'temperature_2m_max,temperature_2m_min,precipitation_probability_max',
    'timezone' => 'Asia/Kuala_Lumpur',
    'forecast_days' => 7
];

// Build API URL
$url = 'https://api.open-meteo.com/v1/forecast?'
     . http_build_query($params);

$forecast = [];
$current = null;
$hourlyTrend = [];
$error = '';

// Check whether PHP cURL is enabled
if (!function_exists('curl_init')) {

    $error = 'PHP cURL is not enabled.';

} else {

    // Initialize API request
    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true
    ]);

    // Execute the request
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false || $http_code !== 200) {

        $error = 'Unable to retrieve weather information.';

    } else {

        // Convert JSON response into a PHP array
        $data = json_decode($response, true);

        if (
            !is_array($data) ||
            empty($data['daily']['time'])
        ) {

            $error = 'Weather data is unavailable.';

        } else {

            $daily = $data['daily'];

            foreach ($daily['time'] as $i => $date) {

                $forecast[] = [
                    'date' => $date,
                    'max_temp' =>
                        $daily['temperature_2m_max'][$i] ?? null,
                    'min_temp' =>
                        $daily['temperature_2m_min'][$i] ?? null,
                    'rain_probability' =>
                        $daily['precipitation_probability_max'][$i] ?? null
                ];
            }

            // Store current weather conditions
            if (
                isset($data['current']) &&
                is_array($data['current']) &&
                isset($data['current']['temperature_2m'])
            ) {
                $current = $data['current'];
            }

            // Prepare the next 8 hourly temperatures
            if (
                $current !== null &&
                isset(
                    $data['hourly']['time'],
                    $data['hourly']['temperature_2m']
                )
            ) {
                // Current hour in the city's local timezone
                $startHour = substr(
                    (string) ($current['time'] ?? ''),
                    0,
                    13
                );

                foreach ($data['hourly']['time'] as $i => $time) {

                    // Skip hours earlier than the current hour
                    if (substr((string) $time, 0, 13) < $startHour) {
                        continue;
                    }

                    $temperature =
                        $data['hourly']['temperature_2m'][$i] ?? null;

                    if (!is_numeric($temperature)) {
                        continue;
                    }

                    $hourNumber = (int) substr($time, 11, 2);

                    $hourlyTrend[] = [
                        'label' =>
                            ($hourNumber % 12 ?: 12)
                            . ($hourNumber < 12 ? 'am' : 'pm'),

                        'temperature' => (float) $temperature
                    ];

                    // Only show the next 8 hours
                    if (count($hourlyTrend) === 8) {
                        break;
                    }
                }
            }

        }
    }
}

// Escape output safely
function weatherEsc($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


// Translate API weather codes into readable conditions
$weatherCode = (int) ($current['weather_code'] ?? -1);
$isDay = (int) ($current['is_day'] ?? 1) === 1;

$weatherIcon = '🌤️';
$weatherDescription = 'Weather information';

if ($weatherCode === 0) {

    $weatherIcon = $isDay ? '☀️' : '🌙';
    $weatherDescription = 'Clear sky';

} elseif (in_array($weatherCode, [1, 2], true)) {

    $weatherIcon = $isDay ? '🌤️' : '☁️';
    $weatherDescription = 'Partly cloudy';

} elseif ($weatherCode === 3) {

    $weatherIcon = '☁️';
    $weatherDescription = 'Overcast';

} elseif (in_array($weatherCode, [45, 48], true)) {

    $weatherIcon = '🌫️';
    $weatherDescription = 'Foggy';

} elseif ($weatherCode >= 95) {

    $weatherIcon = '⛈️';
    $weatherDescription = 'Thunderstorm';

} elseif (in_array($weatherCode, [51, 53, 55, 56, 57], true)) {

    $weatherIcon = '🌦️';
    $weatherDescription = 'Drizzle';

} elseif (in_array(
    $weatherCode,
    [61, 63, 65, 66, 67, 80, 81, 82],
    true
)) {

    $weatherIcon = '🌧️';
    $weatherDescription = 'Rain';

} elseif (in_array(
    $weatherCode,
    [71, 73, 75, 77, 85, 86],
    true
)) {

    $weatherIcon = '🌨️';
    $weatherDescription = 'Snow';
}

// These options match the existing wardrobe form
$occasionOptions = [
    'Casual', 'Formal', 'Work', 'Sports', 'Party'
];

// Read selected occasion from the URL
$selectedOccasion = $_GET['occasion'] ?? '';

// Allow only valid occasion values
if (
    !is_string($selectedOccasion) ||
    (
        $selectedOccasion !== '' &&
        !in_array(
            $selectedOccasion,
            $occasionOptions,
            true
        )
    )
) {
    $selectedOccasion = '';
}

// Read the chosen forecast date
$requestedForecastDate = $_GET['forecast_date'] ?? '';

if (!is_string($requestedForecastDate)) {
    $requestedForecastDate = '';
}

// Find the date in the actual API forecast
$selectedForecast = null;

foreach ($forecast as $forecastDay) {

    if ($forecastDay['date'] === $requestedForecastDate) {
        $selectedForecast = $forecastDay;
        break;
    }
}

// Default to the first available forecast date
if ($selectedForecast === null && !empty($forecast)) {
    $selectedForecast = $forecast[0];
}

$selectedForecastDate =
    $selectedForecast['date'] ?? '';


/* CLOTHING MATCHING */

$suggestionRequested = (
    isset($_GET['forecast_date']) &&
    is_string($_GET['forecast_date']) &&
    $selectedForecast !== null &&
    $_GET['forecast_date'] === $selectedForecastDate
);

$matchingClothes = [];
$weatherTag = '';
$suggestionError = '';
$rainAdvisory = false;

if ($suggestionRequested) {

    // Check whether forecast temperature exists
    if (!is_numeric($selectedForecast['max_temp'] ?? null)) {

        $suggestionError =
            'Temperature forecast unavailable for this date.';

    } else {

        $maxTemperature =
            (float) $selectedForecast['max_temp'];

        // Rule 1: Classify weather using temperature
        if ($maxTemperature >= 28) {

            $weatherTag = 'Hot';

        } elseif ($maxTemperature < 18) {

            $weatherTag = 'Cold';

        } else {

            $weatherTag = 'Mild';
        }

        // Rule 2: Check whether rain advice is useful
        $rainChance =
            $selectedForecast['rain_probability'] ?? null;

        $rainAdvisory =
            is_numeric($rainChance) &&
            (float) $rainChance >= 60;

        // Rule 3: Find clothing belonging to this user
        // that matches the weather tag.
        $sql = '
            SELECT
                clothing_id,
                clothing_name,
                category,
                color,
                image_path,
                weather_suitability,
                occasion
            FROM clothing_items
            WHERE user_id = ?
              AND weather_suitability IN (?, ?)
        ';

        $values = [
            $_SESSION['user_id'],
            $weatherTag,
            'All Weather'
        ];

        // Rule 4: Filter by occasion if selected
        if ($selectedOccasion !== '') {

            $sql .= " AND FIND_IN_SET(?, REPLACE(occasion, ', ', ',')) > 0";

            $values[] = $selectedOccasion;
        }

        $sql .= '
            ORDER BY category ASC, clothing_name ASC
        ';

        try {

            $stmt = $pdo->prepare($sql);

            $stmt->execute($values);

            $matchingClothes =
                $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $suggestionError =
                'Could not load wardrobe suggestions.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Weather | What to Wear?</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <style>
        .weather-page {
            max-width: 1000px;
            margin: 0 auto;
            padding: 48px 24px;
        }

        .weather-page h1 {
            color: var(--primary);
            font-size: 30px;
        }

        .weather-panel {
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 28px;
            margin-top: 28px;
            overflow-x: auto;
        }

        .weather-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        .weather-table th,
                .weather-table td {
            padding: 16px 12px;
            border-bottom: 1px solid var(--border);
        }

        .weather-table th {
            color: var(--tertiary);
            background: var(--neutral);
        }

        .weather-table td {
            color: var(--text);
        }

        @media (max-width: 600px) {
            .weather-page {
                padding: 24px 16px;
            }
            .weather-panel {
                padding: 14px;
            }
        }
        /* Current Weather Card */
        .weather-current {
            margin-top: 24px;
            padding: 28px;
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
            border-radius: 16px;
        }

        .weather-current-top {
            display: flex;
            justify-content: space-between;
            gap: 28px;
            flex-wrap: wrap;
        }

        .weather-current-caption {
            margin: 0 0 12px;
            color: #73717A;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .weather-current-reading {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 12px;
        }

        .weather-current-icon {
            font-size: 60px;
            line-height: 1.2;
        }

        .weather-current-temp {
            color: #64313E;
            font-size: clamp(38px, 5vw, 54px);
            font-weight: 800;
        }

        .weather-current-condition {
            color: #2B2D42;
            font-size: 15px;
            font-weight: 600;
        }

        .weather-current-time {
            color: #73717A;
            font-size: 12px;
        }

        .weather-current-stats {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px 28px;
            align-content: center;
        }

        .weather-current-stats strong {
            color: #73717A;
            font-size: 12px;
        }

        .weather-current-stats p {
            margin: 6px 0 0;
            color: #2B2D42;
            font-size: 17px;
            font-weight: 700;
        }
        /* Hourly Temperature Graph */
        .weather-current-trend {
            margin-top: 28px;
            padding-top: 20px;
            border-top: 1px solid #E6E3E6;
            overflow-x: auto;
        }

        .weather-current-trend h3 {
            margin: 0 0 14px;
            color: #2B2D42;
            font-size: 15px;
        }

        .weather-current-trend svg {
            display: block;
            width: 100%;
            min-width: 560px;
            height: auto;
        }
        /* Responsive layout */
        @media (max-width: 600px) {
            .weather-current {
                padding: 20px;
            }
            .weather-current-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                width: 100%;
            }
            .weather-current-icon {
                font-size: 48px;
            }
        }
        /* Weather & Occasion Selection */
        .weather-suggestion-panel {
            margin-top: 24px;
            padding: 28px;
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
            border-radius: 16px;
        }

        .weather-suggestion-panel h2 {
            margin: 0 0 8px;
            color: #2B2D42;
        }

        .weather-suggestion-form {
            display: flex;
            flex-direction: row;
            align-items: flex-end;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 20px;
        }

        .weather-suggestion-field {
            flex: 1 1 220px;
        }

        .weather-suggestion-field label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .weather-suggestion-field select {
            width: 100%;
            min-height: 46px;
            padding: 12px;
            border: 1px solid #D6DCE2;
            border-radius: 10px;
            background: #FFFFFF;
            color: #2B2D42;
            font: inherit;
        }

        .weather-suggestion-form button {
            width: auto;
            min-height: 46px;
            padding: 12px 22px;
            border: none;
            border-radius: 10px;
            background: #64313E;
            color: #FFFFFF;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }

        .weather-suggestion-form button:hover {
            background: #4D2530;
        }

        .weather-selected-summary {
            margin-top: 20px;
            padding: 16px;
            border-radius: 10px;
            background: #E8F3F8;
            color: #2B2D42;
        }

        .weather-selected-summary p {
            margin: 8px 0;
        }

        @media (max-width: 600px) {
            .weather-suggestion-panel {
                padding: 20px;
            }
            .weather-suggestion-form {
                flex-direction: column;
                align-items: stretch;
            }
            .weather-suggestion-field {
                flex: 0 0 auto;
                width: 100%;
            }
            .weather-suggestion-form button {
                width: 100%;
            }
        }
        /* Weather-based clothing suggestions */
        .weather-matches {
            margin-top: 28px;
        }

        .weather-matches h3 {
            color: #2B2D42;
            margin-bottom: 12px;
        }

        .weather-advisory {
            padding: 14px 18px;
            margin: 16px 0;
            border-radius: 10px;
            background: #E8F3F8;
            color: #2B2D42;
        }

        .weather-match-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-top: 20px;
        }

        .weather-match-card {
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
            border-radius: 12px;
            overflow: hidden;
        }

        .weather-match-image {
            aspect-ratio: 4 / 5;
            background: #F7F8F9;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #73717A;
        }

        .weather-match-image img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .weather-match-details {
            padding: 14px;
        }

        .weather-match-details strong {
            display: block;
            color: #2B2D42;
            margin-bottom: 6px;
        }

        .weather-match-details p {
            margin: 0;
            color: #73717A;
            font-size: 13px;
        }
        /* Dynamic weather advice */
        .weather-context {
            display: flex;
            align-items: flex-start;
            gap: 18px;
            padding: 20px;
            margin: 20px 0;
            background: #FFFFFF;
            border: 1px solid #E6E3E6;
            border-radius: 12px;
        }

        .weather-context-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 64px;
            height: 64px;
            flex-shrink: 0;
            background: #E8F3F8;
            border-radius: 16px;
            font-size: 36px;
            animation: weatherFloat 3s ease-in-out infinite;
        }

        .weather-context-content {
            flex: 1;
        }

        .weather-context-content strong {
            display: block;
            margin-bottom: 8px;
            color: #64313E;
            font-size: 17px;
        }

        .weather-context-content p {
            margin: 0;
            color: #2B2D42;
            font-size: 14px;
            line-height: 1.7;
        }
        /* Gentle floating animation */
        @keyframes weatherFloat {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-5px);
            }
        }
        /* Mobile responsiveness */
        @media (max-width: 600px) {
            .weather-context {
                gap: 12px;
                padding: 16px;
            }
            .weather-context-icon {
                width: 48px;
                height: 48px;
                font-size: 28px;
            }
        }
        /* Respect users who prefer less animation */
        @media (prefers-reduced-motion: reduce) {
            .weather-context-icon {
                animation: none;
            }
        }
        /* Location search and browser-location controls */
        .weather-location-search {
            position: relative;
            margin-top: 24px;
            padding: 24px;
            border: 1px solid #E6E3E6;
            border-radius: 14px;
            background: #FFFFFF;
        }

        .weather-location-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 18px;
        }

        .weather-location-heading h2 {
            margin: 0 0 6px;
            color: #64313E;
            font-size: 20px;
        }

        .weather-location-heading p {
            margin: 0;
            font-size: 14px;
            color: #667085;
        }

        .weather-location-current {
            margin: 0 0 16px;
            padding: 12px 14px;
            border-radius: 9px;
            background: #E8F3F8;
            color: #2B2D42;
        }

        .weather-location-search label {
            display: block;
            margin-bottom: 8px;
            color: #2B2D42;
            font-weight: 600;
        }

        .weather-location-search input {
            width: 100%;
            min-height: 46px;
            padding: 12px 16px;
            border: 1px solid #D6DCE2;
            border-radius: 10px;
            background: #FFFFFF;
            color: #2B2D42;
            font: inherit;
        }

        .weather-location-search input:focus-visible {
            outline: 3px solid #C1DBE8;
            outline-offset: 1px;
        }

        .detect-location-btn {
            width: auto;
            max-width: 100%;
            min-height: 46px;
            padding: 11px 18px;
            border: 1px solid #C1DBE8;
            border-radius: 10px;
            background: #E8F3F8;
            color: #2B2D42;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }

        .detect-location-btn:hover {
            background: #D4E8F2;
        }

        .detect-location-btn:focus-visible,
                .weather-location-option:focus-visible {
            outline: 3px solid #C1DBE8;
            outline-offset: 2px;
        }

        .detect-location-btn:disabled {
            opacity: .65;
            cursor: progress;
        }

        .weather-location-results {
            list-style: none;
            margin: 8px 0 0;
            padding: 0;
            border: 1px solid #E6E3E6;
            border-radius: 10px;
            overflow: hidden;
        }

        .weather-location-results[hidden] {
            display: none;
        }

        .weather-location-results li + li {
            border-top: 1px solid #F0ECEF;
        }

        .weather-location-option {
            display: block;
            width: 100%;
            padding: 14px 16px;
            text-align: left;
            border: none;
            background: #FFFFFF;
            color: #2B2D42;
            font: inherit;
            cursor: pointer;
        }

        .weather-location-option:hover {
            background: #E8F3F8;
        }

        #locationSearchStatus, #locationStatus {
            margin: 8px 0 0;
            color: #667085;
            font-size: 13px;
        }

        .weather-location-warning {
            color: #A14438;
            font-size: 13px;
            margin: 8px 0;
        }

        @media (max-width: 600px) {
            .weather-location-search {
                padding: 18px;
            }
            .weather-location-heading {
                flex-direction: column;
            }
            .detect-location-btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>
<?php $siteNavActive = 'weather'; require __DIR__ . '/../includes/site_nav.php'; ?>

    <main class="weather-page" id="main-content">

        <a href="../dashboard.php" class="back-link">
            ← Back to Dashboard
        </a>

        <h1>Weather Forecast</h1>

        <p>
            Check the weather before planning
            your daily outfits.
        </p>

        <!-- Location choice: search or detect; both use the same coordinate-based forecast. -->
        <section class="weather-location-search" aria-labelledby="weather-location-title">
            <div class="weather-location-heading">
                <div>
                    <h2 id="weather-location-title">Your Weather Location</h2>
                    <p>Search an area or use your device's location (with permission).</p>
                </div>
                <button type="button" id="detectLocationBtn" class="detect-location-btn">
                    📍 Use My Current Location
                </button>
            </div>

            <p class="weather-location-current">
                <strong>Showing weather for:</strong> <?= weatherEsc($city) ?>
                <?php if (!$isCustomLocation): ?>
                    <small> (default location)</small>
                <?php endif; ?>
            </p>

            <?php if ($locationWarning !== ''): ?>
                <p class="weather-location-warning" role="alert"><?= weatherEsc($locationWarning) ?></p>
            <?php endif; ?>

            <label for="locationQuery">Search by area, city or postcode</label>
            <input type="search" id="locationQuery"
                   value="<?= $isCustomLocation ? weatherEsc($city) : '' ?>"
                   placeholder="e.g. Bukit Jalil, Putra Heights"
                   autocomplete="off" maxlength="100"
                   aria-controls="locationResults">

            <ul id="locationResults" class="weather-location-results"
                aria-label="Location suggestions" hidden></ul>
            <p id="locationSearchStatus" role="status" aria-live="polite"></p>
            <p id="locationStatus" role="status" aria-live="polite"></p>
        </section>

                <!-- CURRENT WEATHER CARD -->
        <?php if ($current !== null): ?>

        <section class="weather-current">

            <div class="weather-current-top">

                <div class="weather-current-summary">

                    <p class="weather-current-caption">
                        CURRENT WEATHER · <?= weatherEsc($city) ?>
                    </p>

                    <div class="weather-current-reading">

                        <span class="weather-current-icon"
                            aria-hidden="true">
                            <?= $weatherIcon ?>
                        </span>

                        <strong class="weather-current-temp">
                            <?= number_format(
                                (float) $current['temperature_2m'],
                                0
                            ) ?>°C
                        </strong>

                    </div>

                    <p class="weather-current-condition">
                        <?= weatherEsc($weatherDescription) ?>
                        · Feels like
                        <?= isset($current['apparent_temperature'])
                            ? number_format(
                                (float) $current['apparent_temperature'],
                                0
                            ) . '°C'
                            : 'N/A' ?>
                    </p>

                    <small class="weather-current-time">
                        Weather at
                        <?= weatherEsc(
                            str_replace(
                                'T',
                                ' ',
                                (string) ($current['time'] ?? '')
                            )
                        ) ?>
                        (Malaysia time)
                    </small>

                </div>

                <div class="weather-current-stats">

                    <div>
                        <strong>Humidity</strong>
                        <p>
                            <?= isset($current['relative_humidity_2m'])
                                ? number_format(
                                    (float) $current['relative_humidity_2m'],
                                    0
                                ) . '%'
                                : 'N/A' ?>
                        </p>
                    </div>

                    <div>
                        <strong>Wind</strong>
                        <p>
                            <?= isset($current['wind_speed_10m'])
                                ? number_format(
                                    (float) $current['wind_speed_10m'],
                                    0
                                ) . ' km/h'
                                : 'N/A' ?>
                        </p>
                    </div>

                    <div>
                        <strong>Precipitation</strong>
                        <p>
                            <?= isset($current['precipitation'])
                                ? number_format(
                                    (float) $current['precipitation'],
                                    1
                                ) . ' mm'
                                : 'N/A' ?>
                        </p>
                    </div>

                </div>

            </div>

            <!-- HOURLY TEMPERATURE GRAPH -->
            <?php if (count($hourlyTrend) >= 2): ?>

                <?php
                // Find the lowest and highest values for scaling
                $temperatures = array_column(
                    $hourlyTrend,
                    'temperature'
                );

                $minTemp = min($temperatures);
                $maxTemp = max($temperatures);
                $range = max(1, $maxTemp - $minTemp);

                $plotPoints = [];
                $chartLabels = [];

                foreach ($hourlyTrend as $i => $hourData) {

                    // Horizontal position
                    $x = 25 + (
                        $i * 570 / (count($hourlyTrend) - 1)
                    );

                    // Vertical position: hotter values appear higher
                    $y = 106 - (
                        ($hourData['temperature'] - $minTemp)
                        / $range * 56
                    );

                    $plotPoints[] =
                        round($x, 1) . ',' . round($y, 1);

                    $chartLabels[] = [
                        'x' => round($x, 1),
                        'y' => round($y, 1),
                        'hour' => $hourData['label'],
                        'temp' => $hourData['temperature']
                    ];
                }

                $linePoints = implode(' ', $plotPoints);

                // Fill the space below the temperature line
                $fillPoints =
                    '25,119 ' . $linePoints . ' 595,119';
                ?>

                <div class="weather-current-trend">

                    <h3>Next 8 Hours · Temperature</h3>

                    <svg
                        viewBox="0 0 620 155"
                        role="img"
                        aria-label="Forecast temperature for the next eight hours"
                    >

                        <polygon
                            points="<?= weatherEsc($fillPoints) ?>"
                            fill="#C1DBE8"
                            fill-opacity="0.55"
                        />

                        <polyline
                            points="<?= weatherEsc($linePoints) ?>"
                            fill="none"
                            stroke="#64313E"
                            stroke-width="3"
                            stroke-linejoin="round"
                            stroke-linecap="round"
                        />

                        <?php foreach ($chartLabels as $point): ?>

                            <circle
                                cx="<?= $point['x'] ?>"
                                cy="<?= $point['y'] ?>"
                                r="3"
                                fill="#64313E"
                            />

                            <text
                                x="<?= $point['x'] ?>"
                                y="<?= max(16, $point['y'] - 12) ?>"
                                font-size="12"
                                fill="#2B2D42"
                                text-anchor="middle"
                            >
                                <?= round($point['temp']) ?>°
                            </text>

                            <text
                                x="<?= $point['x'] ?>"
                                y="140"
                                font-size="12"
                                fill="#73717A"
                                text-anchor="middle"
                            >
                                <?= weatherEsc($point['hour']) ?>
                            </text>

                        <?php endforeach; ?>

                    </svg>

                </div>

            <?php endif; ?>

        </section>

        <?php endif; ?>


        <!-- WEATHER & OCCASION SELECTION -->

        <?php if ($selectedForecast !== null): ?>

        <section class="weather-suggestion-panel">

            <h2>Plan Around the Weather</h2>

            <p>
                Choose a forecast date and occasion
                to check clothing suitability.
            </p>

            <form
                method="GET"
                action="index.php"
                class="weather-suggestion-form"
            >

                <!-- Keep the weather location when checking another day/occasion. -->
                <input type="hidden" name="lat" value="<?= weatherEsc($latitude) ?>">
                <input type="hidden" name="lon" value="<?= weatherEsc($longitude) ?>">
                <input type="hidden" name="place" value="<?= weatherEsc($city) ?>">

                <!-- Forecast Date -->
                <div class="weather-suggestion-field">

                    <label for="forecast_date">
                        Forecast Date
                    </label>

                    <select
                        name="forecast_date"
                        id="forecast_date"
                    >

                        <?php foreach ($forecast as $forecastDay): ?>

                            <option
                                value="<?= weatherEsc($forecastDay['date']) ?>"
                                <?= $selectedForecastDate === $forecastDay['date']
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= weatherEsc($forecastDay['date']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- Occasion -->
                <div class="weather-suggestion-field">

                    <label for="occasion">
                        Occasion
                    </label>

                    <select name="occasion" id="occasion">

                        <option value="">
                            Any Occasion
                        </option>

                        <?php foreach ($occasionOptions as $option): ?>

                            <option
                                value="<?= weatherEsc($option) ?>"
                                <?= $selectedOccasion === $option
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= weatherEsc($option) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <button type="submit">
                    Check Suitability
                </button>

            </form>

            <!-- Selected Day Summary -->
            <div class="weather-selected-summary">

                <strong>
                    Forecast for
                    <?= weatherEsc($selectedForecastDate) ?>
                </strong>

                <p>
                    Maximum temperature:

                    <?= is_numeric($selectedForecast['max_temp'])
                        ? number_format(
                            (float) $selectedForecast['max_temp'],
                            1
                        ) . '°C'
                        : 'N/A' ?>

                    &nbsp;·&nbsp;

                    Rain chance:

                    <?= is_numeric($selectedForecast['rain_probability'])
                        ? number_format(
                            (float) $selectedForecast['rain_probability'],
                            0
                        ) . '%'
                        : 'N/A' ?>
                </p>
            </div>

            <!-- MATCHING CLOTHING RESULTS -->

            <?php if ($suggestionRequested): ?>

            <div class="weather-matches">

                <h3>
                    Suggested Clothing
                    (<?= count($matchingClothes) ?>)
                </h3>

                <?php if ($suggestionError !== ''): ?>

                    <p>
                        <?= weatherEsc($suggestionError) ?>
                    </p>

                <?php else: ?>

                    <!-- Dynamic Weather Advice -->
                    <div
                        id="weather-context"
                        class="weather-context"
                        data-weather="<?= weatherEsc($weatherTag) ?>"
                        data-occasion="<?= weatherEsc($selectedOccasion) ?>"
                        data-rain="<?= $rainAdvisory ? '1' : '0' ?>"
                        data-count="<?= count($matchingClothes) ?>"
                    >
                        <span
                            id="weather-context-icon"
                            class="weather-context-icon"
                            aria-hidden="true"
                        >
                            🌤️
                        </span>

                        <div class="weather-context-content">

                            <strong id="weather-context-title">
                                Weather & Outfit Advice
                            </strong>

                            <p id="weather-context-description">
                                Check the forecast and your wardrobe
                                tags for suitable clothing.
                            </p>

                        </div>
                    </div>

                    <!-- Rain Advisory -->
                    <?php if ($rainAdvisory): ?>

                        <p class="weather-advisory">
                            🌧️ High chance of rain.
                            Consider bringing an umbrella.
                            Clothing water resistance is
                            not verified by the current tags.
                        </p>

                    <?php endif; ?>

                    <?php if (empty($matchingClothes)): ?>

                        <p>
                            No clothing matches the selected
                            weather and occasion tags.
                            Check your clothing tags
                            in My Wardrobe.
                        </p>

                    <?php else: ?>

                        <div class="weather-match-grid">

                            <?php foreach ($matchingClothes as $garment): ?>

                                <article class="weather-match-card">

                                    <div class="weather-match-image">

                                        <?php if (!empty($garment['image_path'])): ?>

                                            <img
                                                src="../<?= weatherEsc(
                                                    $garment['image_path']
                                                ) ?>"
                                                alt="<?= weatherEsc(
                                                    $garment['clothing_name']
                                                ) ?>"
                                                loading="lazy"
                                            >

                                        <?php else: ?>

                                            <span>No image available</span>

                                        <?php endif; ?>

                                    </div>

                                    <div class="weather-match-details">

                                        <strong>
                                            <?= weatherEsc(
                                                $garment['clothing_name']
                                            ) ?>
                                        </strong>

                                        <p>
                                            <?= weatherEsc(
                                                $garment['category']
                                            ) ?>
                                            ·
                                            <?= weatherEsc(
                                                $garment['weather_suitability']
                                            ) ?>
                                        </p>

                                    </div>

                                </article>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </div>

            <?php endif; ?>

        </section>

        <?php endif; ?>


        <div class="weather-panel">

            <h2><?= weatherEsc($city) ?></h2>

            <?php if ($error !== ''): ?>

                <div class="error-box">
                    <?= weatherEsc($error) ?>
                </div>

            <?php else: ?>

                <table class="weather-table">

                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Max Temp</th>
                            <th>Min Temp</th>
                            <th>Rain Chance</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($forecast as $day): ?>

                            <tr>
                                <td>
                                    <?= weatherEsc($day['date']) ?>
                                </td>

                                <td>
                                    <?= $day['max_temp'] !== null
                                        ? number_format(
                                            (float) $day['max_temp'], 1
                                        ) . ' °C'
                                        : 'N/A' ?>
                                </td>

                                <td>
                                    <?= $day['min_temp'] !== null
                                        ? number_format(
                                            (float) $day['min_temp'], 1
                                        ) . ' °C'
                                        : 'N/A' ?>
                                </td>

                                <td>
                                    <?= $day['rain_probability'] !== null
                                        ? number_format(
                                            (float) $day['rain_probability'], 0
                                        ) . '%'
                                        : 'N/A' ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

                <p>
                    <small>
                        Forecast data provided by Open-Meteo.
                        Rain chance refers to forecast
                        precipitation probability.
                    </small>
                </p>

            <?php endif; ?>

        </div>

    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const input = document.getElementById('locationQuery');
        const results = document.getElementById('locationResults');
        const searchStatus = document.getElementById('locationSearchStatus');
        const locationStatus = document.getElementById('locationStatus');
        const detectBtn = document.getElementById('detectLocationBtn');
        let searchTimer = null;
        let searchController = null;

        // Both selection methods use this one function to update the weather.
        function loadWeather(latitude, longitude, placeName) {
            const params = new URLSearchParams({
                lat: String(latitude),
                lon: String(longitude),
                place: String(placeName || 'Selected location')
            });
            const previous = new URLSearchParams(window.location.search);
            ['forecast_date', 'occasion'].forEach(function (key) {
                if (previous.has(key)) params.set(key, previous.get(key));
            });
            window.location.assign('index.php?' + params.toString());
        }

        function clearSuggestions() {
            results.replaceChildren();
            results.hidden = true;
        }

        // Debounce to avoid requesting suggestions for every keystroke.
        input.addEventListener('input', function () {
            clearTimeout(searchTimer);
            if (searchController) searchController.abort();
            clearSuggestions();
            const query = input.value.trim();
            if (query.length < 2) {
                searchStatus.textContent = query.length ? 'Enter at least 2 characters.' : '';
                return;
            }
            searchStatus.textContent = 'Searching locations...';
            searchTimer = setTimeout(async function () {
                const controller = new AbortController();
                searchController = controller;
                try {
                    const response = await fetch('search-location.php?q=' + encodeURIComponent(query), {
                        credentials: 'same-origin',
                        signal: controller.signal
                    });
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.error || 'Search failed.');
                    if (input.value.trim() !== query) return;
                    clearSuggestions();
                    const places = Array.isArray(data.results) ? data.results : [];
                    if (!places.length) {
                        searchStatus.textContent = 'No matching locations found.';
                        return;
                    }
                    places.forEach(function (place) {
                        if (typeof place.label !== 'string' ||
                            !Number.isFinite(Number(place.latitude)) ||
                            !Number.isFinite(Number(place.longitude))) return;
                        const item = document.createElement('li');
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'weather-location-option';
                        button.textContent = place.label;
                        button.addEventListener('click', function () {
                            input.value = place.label;
                            clearSuggestions();
                            searchStatus.textContent = 'Loading weather for ' + place.label + '...';
                            loadWeather(place.latitude, place.longitude, place.label);
                        });
                        item.appendChild(button);
                        results.appendChild(item);
                    });
                    results.hidden = results.children.length === 0;
                    searchStatus.textContent = results.children.length
                        ? 'Choose a location from the suggestions.'
                        : 'No matching locations found.';
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        searchStatus.textContent = 'Unable to search locations. Please try again.';
                    }
                }
            }, 350);
        });

        // Request browser permission only when the user presses the button.
        detectBtn.addEventListener('click', function () {
            if (!navigator.geolocation || !window.isSecureContext) {
                locationStatus.textContent = 'Location detection requires a supported browser and a secure connection (localhost or HTTPS).';
                return;
            }
            detectBtn.disabled = true;
            locationStatus.textContent = 'Detecting your location...';
            navigator.geolocation.getCurrentPosition(async function (position) {
                const latitude = position.coords.latitude;
                const longitude = position.coords.longitude;
                let placeName = 'My Current Location';
                locationStatus.textContent = 'Finding your area name...';
                try {
                    const response = await fetch('reverse-location.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ lat: latitude, lon: longitude })
                    });
                    if (response.ok) {
                        const data = await response.json();
                        if (typeof data.location === 'string' && data.location.trim()) {
                            placeName = data.location;
                        }
                    }
                } catch (error) {
                    // The coordinates can still be used even if the name lookup fails.
                    console.warn('Reverse geocoding unavailable:', error);
                }
                locationStatus.textContent = 'Loading weather for ' + placeName + '...';
                loadWeather(latitude, longitude, placeName);
            }, function (error) {
                detectBtn.disabled = false;
                const messages = {
                    1: 'Location permission denied. Please search manually.',
                    2: 'Unable to determine your device location. Please search manually.',
                    3: 'Location request timed out. Please try again.'
                };
                locationStatus.textContent = messages[error.code] || 'Location request failed.';
            }, {
                enableHighAccuracy: true,
                timeout: 12000,
                maximumAge: 0
            });
        });

        // Presentation only: PHP/SQL still decide which clothing actually matches.
        const context = document.getElementById('weather-context');
        if (context) {
        // Read data provided by PHP
        const weather = context.dataset.weather;
        const occasion = context.dataset.occasion;
        const rain = context.dataset.rain === '1';
        const count = Number(context.dataset.count);

        const icon = document.getElementById('weather-context-icon');
        const title = document.getElementById('weather-context-title');
        const description = document.getElementById('weather-context-description');

        // 1. Temperature-based advice
        const weatherTips = {
            Hot:
                'Warm conditions: breathable and lightweight clothing may feel more comfortable.',

            Mild:
                'Mild conditions: comfortable everyday clothing and flexible layers may be suitable.',

            Cold:
                'Cooler conditions: consider wearing additional layers.'
        };

        // 2. Occasion-based advice
        const occasionTips = {
            Casual:
                'For casual activities, prioritize comfort.',

            Formal:
                'For formal occasions, choose clothing that matches the dress code.',

            Work:
                'For work, choose practical and workplace-appropriate clothing.',

            Sports:
                'For sports, prioritize freedom of movement and breathable fabrics.',

            Party:
                'For parties, consider the venue and dress code.'
        };

        // 3. Choose the weather icon
        if (rain) {
            icon.textContent = '🌧️';
        } else if (weather === 'Hot') {
            icon.textContent = '☀️';
        } else if (weather === 'Mild') {
            icon.textContent = '🌤️';
        } else {
            icon.textContent = '☁️';
        }

        // 4. Prepare the advice
        const weatherAdvice =
            weatherTips[weather] ||
            'Check the weather before choosing an outfit.';

        const occasionAdvice =
            occasionTips[occasion] ||
            'Clothing from any occasion category can be considered.';

        // 5. Explain the matching results
        let resultAdvice = '';

        if (count === 0) {
            title.textContent = 'No Exact Wardrobe Match';

            resultAdvice =
                'No clothing matches both filters. Try Any Occasion or review your clothing tags.';

        } else {
            title.textContent = 'Weather & Outfit Advice';

            resultAdvice =
                count + ' clothing item' +
                (count === 1 ? '' : 's') +
                ' matched your saved wardrobe tags.';
        }

        // 6. Display the contextual explanation
        description.textContent =
            weatherAdvice + ' ' +
            occasionAdvice + ' ' +
            resultAdvice;
        }
    });
    </script>
</body>
</html>
