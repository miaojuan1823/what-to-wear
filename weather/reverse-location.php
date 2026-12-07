
<?php
require_once __DIR__ . '/../includes/session.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Send a JSON response to JavaScript
function locationResponse(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

// Coordinates must be sent through POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    locationResponse(405, ['error' => 'Method not allowed.']);
}

// Read JSON sent from JavaScript
$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)
    || !isset($input['lat'], $input['lon'])
    || !is_numeric($input['lat'])
    || !is_numeric($input['lon'])) {
    locationResponse(400, ['error' => 'Invalid coordinates.']);
}

$lat = (float) $input['lat'];
$lon = (float) $input['lon'];

// Validate geographical coordinates
if (!is_finite($lat) || !is_finite($lon)
    || $lat < -90 || $lat > 90
    || $lon < -180 || $lon > 180) {
    locationResponse(400, ['error' => 'Coordinates are out of range.']);
}

// Read private API key
require_once __DIR__ . '/../config/local.php';

if (empty($geoapify_api_key)) {
    locationResponse(500, [
        'error' => 'Geocoding is not configured yet.'
    ]);
}

if (!function_exists('curl_init')) {
    locationResponse(500, [
        'error' => 'PHP cURL is unavailable.'
    ]);
}

// Build Geoapify request
$url = 'https://api.geoapify.com/v1/geocode/reverse?'
    . http_build_query([
        'lat' => $lat,
        'lon' => $lon,
        'format' => 'json',
        'limit' => 1,
        'lang' => 'en',
        'apiKey' => $geoapify_api_key
    ]);

// Retrieve place information
$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_SSL_VERIFYPEER => true
]);

$response = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response === false || $status !== 200) {
    locationResponse(502, [
        'error' => 'Could not look up this location.'
    ]);
}

// Convert response into PHP array
$data = json_decode($response, true);
$place = $data['results'][0] ?? null;

if (!is_array($place)) {
    locationResponse(404, [
        'error' => 'No nearby place name was found.'
    ]);
}

// Prefer a neighbourhood, then its city
$area = trim((string) (
    $place['suburb']
    ?? $place['district']
    ?? $place['city']
    ?? ''
));

$city = trim((string) (
    $place['city']
    ?? $place['county']
    ?? $place['state']
    ?? ''
));

$name = $area;

if ($city !== '' && strcasecmp($city, $area) !== 0) {
    $name = $area !== ''
        ? $area . ', ' . $city
        : $city;
}

// Send only a readable area name to JavaScript
locationResponse(200, [
    'location' => $name !== '' ? $name : 'Nearby area'
]);
