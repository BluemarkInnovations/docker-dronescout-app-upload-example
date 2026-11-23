<?php
// Receives Remote ID detections from the DroneScout pro app ("Push to External
// Server", own server) and stores them in the table `data`.
//
// The app sends one HTTP POST per detection (at most one per second per drone):
// gzip-compressed JSON with HTTP Basic authentication. The format is described
// in README.md. Configuration is in .env.
//
// The status code matters to the app:
// - 200: received. The app treats every other code as a failure.
// - 401: wrong username or password ("Test Server" checks this).
// - Detections the app couldn't deliver (no connection, no answer within a
//   second, or a 5xx answer) are sent again later, for up to 24 hours, until
//   they get a 200. So the same detection can arrive twice, and messages we
//   deliberately don't store are answered with 200 as well.

declare(strict_types=1);

const MAX_JSON_BYTES = 1024 * 1024;

function answer(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    if ($status === 401) {
        header('WWW-Authenticate: Basic realm="DroneScout"');
    }
    echo $message, "\n";
    exit;
}

/** The value at a path in nested arrays; null if any part of it is missing. */
function at(array $data, string ...$path): mixed
{
    $value = $data;
    foreach ($path as $key) {
        if (!is_array($value) || !isset($value[$key])) {
            return null;
        }
        $value = $value[$key];
    }
    return $value;
}

/** Non-empty text, cut to the size of the database column. */
function text(mixed $value, int $maxLength): ?string
{
    if (!is_string($value) || trim($value, " \0") === '') {
        return null;
    }
    return mb_substr(trim($value, " \0"), 0, $maxLength);
}

/** A number; the app sends the phone position as text. */
function number(mixed $value): ?float
{
    return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
}

/** An ISO 8601 date/time in the form the database expects. */
function dateTime(mixed $value, bool $toUtc = false): ?string
{
    if (!is_string($value) || $value === '') {
        return null;
    }
    try {
        $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
    } catch (Exception) {
        return null;
    }
    if ($toUtc) {
        $date = $date->setTimezone(new DateTimeZone('UTC'));
    }
    return $date->format('Y-m-d H:i:s.u');
}

/**
 * The drone's identity as [id, id type]. A drone can broadcast other IDs than a
 * serial number; app versions before 26.11.1 then leave `serialNumber` empty in
 * messages that are sent again.
 */
function identity(array $detection): array
{
    foreach (['serialNumber', 'CAARegistrationID', 'UTMAssignedID', 'specificSessionID'] as $type) {
        // UTM and session IDs are binary: uasIdHex is their readable form.
        $id = text(at($detection, 'basicIdMessages', $type, 'uasIdHex'), 64)
            ?? text(at($detection, 'basicIdMessages', $type, 'uasId'), 64);
        if ($id !== null) {
            return [$id, $type];
        }
    }
    return [text(at($detection, 'serialNumber'), 64), null];
}

function database(): PDO
{
    return new PDO('mysql:host=db;dbname=data;charset=utf8mb4', 'dronescout', (string) getenv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 3,
    ]);
}

// --- Login ---

$username = (string) getenv('APP_USERNAME');
$password = (string) getenv('APP_PASSWORD');
if ($username === '' || $password === '') {
    answer(500, 'Server not configured');
}
$userOk = hash_equals($username, (string) ($_SERVER['PHP_AUTH_USER'] ?? ''));
$passwordOk = hash_equals($password, (string) ($_SERVER['PHP_AUTH_PW'] ?? ''));
if (!$userOk || !$passwordOk) {
    answer(401, 'Unauthorized');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    answer(405, 'Only POST is supported');
}

// --- Read the message ---

$body = (string) file_get_contents('php://input');
if (str_starts_with($body, "\x1f\x8b")) {
    // The limit protects against a small file that unpacks to gigabytes.
    $body = @gzdecode($body, MAX_JSON_BYTES);
    if ($body === false) {
        answer(400, 'Invalid gzip data');
    }
}
if (!mb_check_encoding($body, 'UTF-8')) {
    // App versions before 26.11.1 send accented letters as ISO 8859-1.
    $body = mb_convert_encoding($body, 'UTF-8', 'ISO-8859-1');
}
$detection = json_decode($body, true, 32);
if (!is_array($detection)) {
    answer(400, 'Invalid JSON');
}
if (getenv('LOG_PAYLOADS') === '1') {
    error_log($body);
}

try {
    // --- "Test Server" button: no detection, only check that everything works ---

    if (at($detection, 'api') === 'health') {
        database()->query('SELECT 1 FROM data LIMIT 1');
        answer(200, 'OK');
    }

    // --- Store the detection ---

    [$id, $idType] = identity($detection);
    if ($id === null) {
        // The drone's ID hasn't been received yet, only e.g. its position.
        answer(200, 'Ignored: no ID');
    }

    $transports = ['Bluetooth Legacy', 'Bluetooth Long Range', 'Wi-Fi NaN', 'Wi-Fi Beacon'];
    $source = at($detection, 'metadata', 'source');

    $row = [
        // Time of the phone, in the phone's own time zone.
        'timestamp' => dateTime(at($detection, 'lastUpdate')),
        // The same in UTC. Not sent by app versions before 26.11.1.
        'timestamp_utc' => dateTime(at($detection, 'lastUpdateUtc'), toUtc: true),
        'serial_number' => $id,
        'id_type' => $idType,
        'type' => text(at($detection, 'uaType'), 32),
        'manufacturer' => text(at($detection, 'manufacturer'), 64),
        'model' => text(at($detection, 'model'), 64),
        'standard' => text(at($detection, 'standard'), 32),
        'transport' => is_int($source) ? ($transports[$source] ?? null) : null,
        'mac_address' => text(at($detection, 'metadata', 'macAddress'), 64),

        'latitude' => number(at($detection, 'locationMessage', 'lat')),
        'longitude' => number(at($detection, 'locationMessage', 'lon')),
        'altitude_geodetic' => number(at($detection, 'locationMessage', 'altitudeGeodetic')),
        'altitude_pressure' => number(at($detection, 'locationMessage', 'altitudePressure')),
        'height' => number(at($detection, 'locationMessage', 'height')),
        'height_type' => text(at($detection, 'locationMessage', 'heightType'), 32),
        'direction' => number(at($detection, 'locationMessage', 'direction')),
        'horizontal_speed' => number(at($detection, 'locationMessage', 'horizontalSpeed')),
        'vertical_speed' => number(at($detection, 'locationMessage', 'verticalSpeed')),
        'status' => text(at($detection, 'locationMessage', 'status'), 32),

        'operator_latitude' => number(at($detection, 'systemDataMessage', 'operatorLocation', 'lat')),
        'operator_longitude' => number(at($detection, 'systemDataMessage', 'operatorLocation', 'lon')),
        'operator_altitude' => number(at($detection, 'systemDataMessage', 'operatorAltitude')),
        'operator_location_type' => text(at($detection, 'systemDataMessage', 'operatorLocationType'), 32),
        'operator_id' => text(at($detection, 'operatorIdMessage', 'operatorId'), 64),
        'description' => text(at($detection, 'selfIdMessage', 'description'), 64),
        'eu_category' => text(at($detection, 'systemDataMessage', 'classification', 'category'), 32),
        'eu_class' => text(at($detection, 'systemDataMessage', 'classification', 'class'), 32),

        // The phone that received the drone. App versions before 26.11.1 leave it out
        // of messages that are sent again.
        'sensor_source' => text(at($detection, 'sensor', 'source'), 128),
        'sensor_timestamp' => dateTime(at($detection, 'sensor', 'timestamp'), toUtc: true),
        'sensor_latitude' => number(at($detection, 'sensor', 'location', 'latitude')),
        'sensor_longitude' => number(at($detection, 'sensor', 'location', 'longitude')),
    ];

    $columns = implode(', ', array_map(fn ($name) => "`$name`", array_keys($row)));
    $values = implode(', ', array_fill(0, count($row), '?'));
    // A detection that is already stored (unique key) is left as it is.
    $statement = database()->prepare(
        "INSERT INTO data (received_at, $columns) VALUES (UTC_TIMESTAMP(6), $values) ON DUPLICATE KEY UPDATE id = id"
    );
    $statement->execute(array_values($row));
} catch (PDOException $e) {
    error_log('Database error: ' . $e->getMessage());
    answer(503, 'Database error, see the server log');
}

answer(200, 'OK');
