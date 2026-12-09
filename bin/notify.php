<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/notifications.php';
echo 'Уведомлений обработано: ' . process_notifications('deliver_notification') . PHP_EOL;
