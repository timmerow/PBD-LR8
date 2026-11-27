<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Устройство должно отправить GET-запрос.');
}

$requestedId = null;
if (array_key_exists('ID', $_GET)) {
    $requestedId = filter_var($_GET['ID'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 4294967295],
    ]);
    if ($requestedId === false) {
        http_response_code(400);
        exit('Некорректный ID устройства.');
    }
}

function rejectDeviceCredentials(): never
{
    header('WWW-Authenticate: Basic realm="LR8 devices"');
    http_response_code(401);
    exit('Требуется действующий логин и пароль устройства.');
}

$login = $_SERVER['PHP_AUTH_USER'] ?? '';
$password = $_SERVER['PHP_AUTH_PW'] ?? '';
if (!preg_match('/\A[a-z0-9_-]{1,64}\z/', $login) || $password === '') {
    rejectDeviceCredentials();
}

$term = $_GET['Term'] ?? null;
$relay = $_GET['Rele'] ?? null;
if ($term !== null && (!is_string($term) || !preg_match('/\A-?[0-9]{1,5}\z/', $term))) {
    http_response_code(400);
    exit('Term должен содержать температуру в десятых долях градуса.');
}
if ($relay !== null && $relay !== '0' && $relay !== '1') {
    http_response_code(400);
    exit('Rele должен быть равен 0 или 1.');
}

$transactionStarted = false;

try {
    $db = connectDatabase();

    $credentials = $db->prepare(
        'SELECT DEVICE_ID, PASSWORD_HASH FROM DEVICE_CREDENTIALS WHERE LOGIN = ?'
    );
    $credentials->bind_param('s', $login);
    $credentials->execute();
    $device = $credentials->get_result()->fetch_assoc();

    if ($device === null || !password_verify($password, $device['PASSWORD_HASH'])) {
        rejectDeviceCredentials();
    }

    $deviceId = (int) $device['DEVICE_ID'];
    if ($requestedId !== null && $requestedId !== $deviceId) {
        http_response_code(403);
        exit('Этот логин относится к другому устройству.');
    }

    $db->begin_transaction();
    $transactionStarted = true;

    $recordRequest = $db->prepare(
        'INSERT INTO DEVICE_REQUEST_LIMIT (DEVICE_ID) VALUES (?)
         ON DUPLICATE KEY UPDATE DEVICE_ID = DEVICE_REQUEST_LIMIT.DEVICE_ID'
    );
    $recordRequest->bind_param('i', $deviceId);
    $recordRequest->execute();

    $limit = $db->prepare(
        'SELECT BLOCKED_UNTIL IS NOT NULL AS DEVICE_BLOCKED
         FROM DEVICE_REQUEST_LIMIT WHERE DEVICE_ID = ?'
    );
    $limit->bind_param('i', $deviceId);
    $limit->execute();
    $access = $limit->get_result()->fetch_assoc();
    if ((int) $access['DEVICE_BLOCKED'] === 1) {
        $db->commit();
        http_response_code(429);
        exit('Устройство временно заблокировано из-за частых запросов.');
    }

    $poll = $db->prepare('SELECT COMMAND FROM COMMAND_TABLE WHERE DEVICE_ID = ?');
    $poll->bind_param('i', $deviceId);
    $poll->execute();
    $status = $poll->get_result()->fetch_assoc();

    if ($term !== null) {
        $temperature = (int) $term / 10;
        $saveTemperature = $db->prepare(
            'INSERT INTO TEMPERATURE_TABLE (DEVICE_ID, TEMPERATURE)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE TEMPERATURE = ?, DATE_TIME = CURRENT_TIMESTAMP'
        );
        $saveTemperature->bind_param('idd', $deviceId, $temperature, $temperature);
        $saveTemperature->execute();
    }

    if ($relay !== null) {
        $outState = (int) $relay;
        $saveRelay = $db->prepare(
            'INSERT INTO OUT_STATE_TABLE (DEVICE_ID, OUT_STATE)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE OUT_STATE = ?, DATE_TIME = CURRENT_TIMESTAMP'
        );
        $saveRelay->bind_param('iii', $deviceId, $outState, $outState);
        $saveRelay->execute();
    }

    $db->commit();

    echo 'COMMAND ' . ($status['COMMAND'] ?? '?') . ' EOC';
} catch (mysqli_sql_exception $exception) {
    if ($transactionStarted) {
        $db->rollback();
    }
    error_log($exception->getMessage());
    http_response_code(503);
    exit('Не удалось выполнить обмен с устройством.');
}
