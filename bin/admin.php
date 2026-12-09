<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/pages.php';
require dirname(__DIR__) . '/app/admin.php';

if ($argc !== 3) {
    fwrite(STDERR, "Использование: php bin/admin.php login admin|manager. Пароль читается из stdin.\n");
    exit(2);
}
try {
    set_account($argv[1], rtrim((string) fgets(STDIN), "\r\n"), $argv[2], 'cli');
    echo 'Учетная запись сохранена.' . PHP_EOL;
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(2);
}
