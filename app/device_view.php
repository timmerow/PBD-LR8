<?php
declare(strict_types=1);

function renderDeviceStatus(int $deviceId, array $device): void
{
    $temperature = $device['TEMPERATURE'] === null
        ? 'Нет показаний'
        : number_format((float) $device['TEMPERATURE'], 2, ',', ' ') . ' °C';
    $relay = match ($device['OUT_STATE'] === null ? null : (int) $device['OUT_STATE']) {
        0 => 'Выключено',
        1 => 'Включено',
        default => 'Нет данных',
    };
    ?>
    <section>
        <h2><?= htmlspecialchars($device['NAME'], ENT_QUOTES, 'UTF-8') ?> (ID <?= $deviceId ?>)</h2>
        <?php if ((int) $device['DEVICE_BLOCKED'] === 1): ?>
            <p><strong>Подозрительная активность:</strong> устройство слишком часто обращалось к серверу. Обмен временно заблокирован.</p>
        <?php endif; ?>
        <?php if ((int) $device['USER_BLOCKED'] === 1): ?>
            <p>Управление временно заблокировано. Обновите страницу через 30 секунд.</p>
        <?php else: ?>
            <dl>
                <dt>Температура</dt>
                <dd><?= $temperature ?></dd>
                <dt>Фактическое состояние реле</dt>
                <dd><?= $relay ?></dd>
            </dl>
            <form method="post">
                <input type="hidden" name="device_id" value="<?= $deviceId ?>">
                <button type="submit" name="relay" value="1">Включить реле</button>
                <button type="submit" name="relay" value="0">Выключить реле</button>
            </form>
            <p><a href="history.php?ID=<?= $deviceId ?>">История управления</a></p>
        <?php endif; ?>
    </section>
    <?php
}
