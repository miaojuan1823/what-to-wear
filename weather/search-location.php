
<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Return JSON to JavaScript
function searchResponse(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

// This endpoint only accepts GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    searchResponse(405, ['error' => 'Method not allowed.']);
}

// Read the search term
$rawQuery = $_GET['q'] ?? '';

if (!is_string($rawQuery)) {
    searchResponse(400, ['error' => 'Invalid search text.']);
}

$query = trim($rawQuery);

// Validate search length
if (strlen($query) < 2 || strlen($query) > 100) {
    searchResponse(400, [
        'error' => 'Enter 2 to 100 characters.'
    ]);
}

// Use the existing Geoapify key
require_once __DIR__ . '/../config/local.php';

if (empty($geoapify_api_key)) {
    searchResponse(500, [
        'error' => 'Location search is not configured.'
    ]);
}

if (!function_exists('curl_init')) {
    searchResponse(500, [
        'error' => 'PHP cURL is unavailable.'
    ]);
}

// Build the Geoapify search request
$url = 'https://api.geoapify.com/v1/geocode/autocomplete?'
    . http_build_query([
        'text' => $query,
        'format' => 'json',
        'filter' => 'countrycode:my',
        'limit' => 5,
        'lang' => 'en',
        'apiKey' => $geoapify_api_key
    ]);

// Send request to Geoapify
$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_SSL_VERIFYPEER => true
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

// Check for API errors
if ($response === false || $httpCode !== 200) {
    searchResponse(502, [
        'error' => 'Location search is temporarily unavailable.'
    ]);
}

// Convert JSON into a PHP array
$data = json_decode($response, true);

if (
    !is_array($data) ||
    !isset($data['results']) ||
    !is_array($data['results'])
) {
    searchResponse(502, [
        'error' => 'Invalid location search response.'
    ]);
}

// Prepare location suggestions
$results = [];

foreach ($data['results'] as $place) {

    if (
        !is_array($place) ||
        !is_numeric($place['lat'] ?? null) ||
        !is_numeric($place['lon'] ?? null)
    ) {
        continue;
    }

    $label = trim((string) (
        $place['formatted'] ?? $place['name'] ?? ''
    ));

    if ($label === '') {
        continue;
    }

    $results[] = [
        'label' => $label,
        'latitude' => (float) $place['lat'],
        'longitude' => (float) $place['lon']
    ];
}

// Send suggestions back to the browser
searchResponse(200, [
    'results' => $results
]);
