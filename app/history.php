<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

header('Content-Type: text/html; charset=UTF-8');

$deviceId = filter_var($_GET['ID'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 4294967295],
]);
if ($deviceId === false) {
    http_response_code(400);
    exit('Укажите корректный ID устройства.');
}

try {
    $db = connectDatabase();
    $deviceQuery = $db->prepare('SELECT NAME FROM DEVICE_TABLE WHERE DEVICE_ID = ?');
    $deviceQuery->bind_param('i', $deviceId);
    $deviceQuery->execute();
    $device = $deviceQuery->get_result()->fetch_assoc();

    if ($device === null) {
        http_response_code(404);
        exit('Устройство не найдено.');
    }

    $history = $db->prepare(
        'SELECT COMMAND, CREATED_AT
         FROM COMMAND_HISTORY
         WHERE DEVICE_ID = ?
         ORDER BY HISTORY_ID DESC'
    );
    $history->bind_param('i', $deviceId);
    $history->execute();
    $entries = $history->get_result();
} catch (mysqli_sql_exception $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    exit('Не удалось загрузить историю управления.');
}
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>История управления</title>
</head>
<body>
<main>
    <h1>История управления</h1>
    <p><?= htmlspecialchars($device['NAME'], ENT_QUOTES, 'UTF-8') ?> (ID <?= $deviceId ?>)</p>
    <p><a href="index.php">К списку устройств</a></p>
    <?php if ($entries->num_rows === 0): ?>
        <p>Команд пока нет.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th scope="col">Дата и время</th><th scope="col">Команда</th></tr>
            </thead>
            <tbody>
                <?php while ($entry = $entries->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars(substr($entry['CREATED_AT'], 0, 19), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= (int) $entry['COMMAND'] === 1 ? 'Включить реле' : 'Выключить реле' ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    <?php endif; ?>
</main>
</body>
</html>
