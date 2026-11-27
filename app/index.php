<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/device_view.php';

header('Content-Type: text/html; charset=UTF-8');

$command = null;
$deviceId = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $value = $_POST['relay'] ?? null;
    if ($value !== '0' && $value !== '1') {
        http_response_code(400);
        exit('Допустимы только команды включения и выключения.');
    }
    $deviceId = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 4294967295],
    ]);
    if ($deviceId === null || $deviceId === false) {
        http_response_code(400);
        exit('Укажите корректный ID устройства.');
    }
    $command = (int) $value;
}

try {
    $db = connectDatabase();

    if ($command !== null) {
        $db->begin_transaction();
        try {
            $check = $db->prepare(
                'SELECT DEVICE_ID FROM DEVICE_TABLE WHERE DEVICE_ID = ? FOR UPDATE'
            );
            $check->bind_param('i', $deviceId);
            $check->execute();
            if ($check->get_result()->fetch_assoc() === null) {
                $db->rollback();
                http_response_code(404);
                exit('Устройство не найдено.');
            }

            $limit = $db->prepare(
                'SELECT DEVICE_ID FROM USER_DEVICE_LIMIT
                 WHERE DEVICE_ID = ? AND BLOCKED_UNTIL > CURRENT_TIMESTAMP(6)
                 FOR UPDATE'
            );
            $limit->bind_param('i', $deviceId);
            $limit->execute();
            if ($limit->get_result()->fetch_assoc() !== null) {
                $db->rollback();
                http_response_code(429);
                exit('Управление этим устройством временно заблокировано.');
            }

            $save = $db->prepare(
                'INSERT INTO COMMAND_TABLE (DEVICE_ID, COMMAND)
                 VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE COMMAND = ?, DATE_TIME = CURRENT_TIMESTAMP'
            );
            $save->bind_param('iii', $deviceId, $command, $command);
            $save->execute();

            $history = $db->prepare(
                'INSERT INTO COMMAND_HISTORY (DEVICE_ID, COMMAND) VALUES (?, ?)'
            );
            $history->bind_param('ii', $deviceId, $command);
            $history->execute();
            $db->commit();
        } catch (mysqli_sql_exception $exception) {
            $db->rollback();
            throw $exception;
        }
        header('Location: index.php', true, 303);
        exit;
    }

    $devices = $db->query(
        'SELECT d.DEVICE_ID, d.NAME, t.TEMPERATURE, r.OUT_STATE,
                COALESCE(l.BLOCKED_UNTIL > CURRENT_TIMESTAMP(6), 0) AS USER_BLOCKED,
                COALESCE(a.BLOCKED_UNTIL > CURRENT_TIMESTAMP(6), 0) AS DEVICE_BLOCKED
         FROM DEVICE_TABLE AS d
         LEFT JOIN TEMPERATURE_TABLE AS t ON t.DEVICE_ID = d.DEVICE_ID
         LEFT JOIN OUT_STATE_TABLE AS r ON r.DEVICE_ID = d.DEVICE_ID
         LEFT JOIN USER_DEVICE_LIMIT AS l ON l.DEVICE_ID = d.DEVICE_ID
         LEFT JOIN DEVICE_REQUEST_LIMIT AS a ON a.DEVICE_ID = d.DEVICE_ID
         ORDER BY d.DEVICE_ID'
    );
} catch (mysqli_sql_exception $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    exit('Не удалось выполнить операцию с базой данных.');
}

?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Управление устройствами</title>
</head>
<body>
    <main>
        <h1>Управление устройствами</h1>
        <?php if ($devices->num_rows === 0): ?>
            <p>Устройств пока нет.</p>
        <?php endif; ?>
        <?php while ($device = $devices->fetch_assoc()): ?>
            <?php renderDeviceStatus((int) $device['DEVICE_ID'], $device); ?>
        <?php endwhile; ?>
    </main>
</body>
</html>
