<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/core.php';

db();
$directory = dirname(config('database')) . '/backups';
if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
    throw new RuntimeException('Каталог резервных копий недоступен');
}
$path = $directory . '/store-' . gmdate('Y-m-d-His') . '-' . substr(token(), 0, 8) . '.sqlite';
try {
    query('VACUUM INTO ?', [$path]);
    $copy = new PDO('sqlite:' . $path);
    if ($copy->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
        throw new RuntimeException('Проверка резервной копии не пройдена');
    }
} catch (Throwable $error) {
    if (is_file($path)) {
        unlink($path);
    }
    throw $error;
}
foreach (glob($directory . '/store-*.sqlite') as $backup) {
    if (filemtime($backup) < time() - 14 * 86400) {
        unlink($backup);
    }
}
echo basename($path) . PHP_EOL;
