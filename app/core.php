<?php
declare(strict_types=1);

require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/dish_details.php';

const BRAND = 'Шашлык доставка';
const PHONE = '+7 (996) 977-18-43';
const TEL = '+79969771843';
const SHOWROOM = 'Москва, Волжский бульвар, д. 51';
const PROMO = 'NEW10';
const PROMO_PERCENT = 10;
const STATUS = [
    'new' => 'Новый', 'confirmed' => 'Подтверждён', 'cooking' => 'Готовится',
    'courier_wait' => 'Ждём курьера', 'delivery' => 'В доставке', 'delivered' => 'Доставлен', 'cancelled' => 'Отменён',
];
const CUSTOMER_STATUS = [
    'new' => 'Заказ получен', 'confirmed' => 'Принят', 'cooking' => 'Готовится',
    'courier_wait' => 'Ждём курьера', 'delivery' => 'Передан курьеру', 'delivered' => 'Вручён',
];
const NEXT_STATUS = [
    'new' => ['confirmed', 'cancelled'], 'confirmed' => ['cooking', 'cancelled'],
    'cooking' => ['courier_wait', 'cancelled'], 'courier_wait' => ['delivery', 'cancelled'],
    'delivery' => ['delivered', 'cancelled'],
    'delivered' => [], 'cancelled' => [],
];

function config(string $key): mixed
{
    static $config;
    $config ??= (is_file(dirname(__DIR__) . '/config.local.php') ? require dirname(__DIR__) . '/config.local.php' : []) + [
        'origin' => getenv('SHASHLYK_ORIGIN') ?: 'https://shashlykdostavka.ru',
        'menu_cdn_revision' => getenv('SHASHLYK_MENU_CDN_REVISION') ?: '',
        'database' => getenv('SHASHLYK_DATABASE') ?: dirname(__DIR__) . '/var/store.sqlite',
        'orders_enabled' => getenv('SHASHLYK_ORDERS_ENABLED') === '1',
        'indexing_enabled' => getenv('SHASHLYK_INDEXING_ENABLED') === '1',
        'email' => 'glsfull@ya.ru',
        'sender' => 'orders@shashlykdostavka.ru',
        'merchant' => '',
        'payment_shop' => '',
        'payment_secret' => '',
        'receipt_vat_code' => 0,
    ];
    return $config[$key] ?? null;
}

function db(): PDO
{
    static $db;
    if ($db) {
        return $db;
    }
    umask(0077);
    $filename = config('database');
    $dir = dirname($filename);
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Каталог базы недоступен');
    }
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    $fold = static fn(string $value): string => mb_strtolower($value);
    if (class_exists(Pdo\Sqlite::class)) {
        $db = new Pdo\Sqlite('sqlite:' . $filename, null, null, $options);
        $db->createFunction('casefold', $fold, 1, Pdo\Sqlite::DETERMINISTIC);
    } else {
        $db = new PDO('sqlite:' . $filename, null, null, $options);
        $db->sqliteCreateFunction('casefold', $fold, 1, PDO::SQLITE_DETERMINISTIC);
    }
    $db->exec('PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON;');
    $version = (int) $db->query('PRAGMA user_version')->fetchColumn();
    if ($version < 2) {
        if ($version === 0) {
            $db->exec('PRAGMA journal_mode = WAL;');
        }
        $db->exec('BEGIN IMMEDIATE');
        try {
            if ((int) $db->query('PRAGMA user_version')->fetchColumn() === 0) {
                $db->exec(file_get_contents(__DIR__ . '/schema.sql'));
                $product = $db->prepare('INSERT INTO products(slug, name, category, meat, marinade, weight, price, image, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                foreach (INITIAL_PRODUCTS as $values) {
                    $product->execute($values);
                }
                $db->exec("INSERT INTO zones(name, fee, minimum, note) VALUES ('Москва в пределах МКАД', 390, 1500, 'Проверяем адрес при подтверждении.'), ('Ближнее Подмосковье', 690, 2500, 'Химки, Красногорск, Одинцово, Мытищи, Реутов и Люберцы. Адрес согласует менеджер.'); PRAGMA user_version = 1;");
            }
            if ((int) $db->query('PRAGMA user_version')->fetchColumn() === 1) {
                $db->exec(file_get_contents(__DIR__ . '/schema-v2.sql'));
            }
            $db->exec('COMMIT');
        } catch (Throwable $error) {
            $db->exec('ROLLBACK');
            throw $error;
        }
    }
    return $db;
}

function query(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function rows(string $sql, array $params = []): array
{
    return query($sql, $params)->fetchAll();
}

function row(string $sql, array $params = []): ?array
{
    return query($sql, $params)->fetch() ?: null;
}

function settings(): array
{
    static $settings;
    return $settings ??= query('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function indexing_enabled(): bool
{
    return (settings()['indexing_enabled'] ?? (config('indexing_enabled') ? '1' : '0')) === '1';
}

function orders_enabled(): bool
{
    return (settings()['orders_enabled'] ?? (config('orders_enabled') ? '1' : '0')) === '1';
}

function showroom(array $settings): string
{
    return ($settings['business_address'] ?? '') ?: SHOWROOM;
}

function seller_details(array $settings): string
{
    return ($settings['legal_name'] ?? '') ?: 'ООО «Ромашка» — демонстрационное наименование. Реквизиты продавца и оператора данных уточняются.';
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(int $value): string
{
    return number_format($value, 0, ',', ' ') . ' ₽';
}

function token(): string
{
    return bin2hex(random_bytes(24));
}

function origin(string $path = ''): string
{
    return rtrim(config('origin'), '/') . $path;
}

function menu_cdn(): string
{
    $revision = (string) config('menu_cdn_revision');
    return preg_match('/\A[0-9a-f]{40}\z/', $revision)
        ? 'https://cdn.jsdelivr.net/gh/glsfull/shashlykdostavka@' . $revision . '/public'
        : '';
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('shashlyk_session');
    session_set_cookie_params([
        'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start(['use_strict_mode' => 1]);
    $_SESSION['csrf'] ??= token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'], input('csrf', 100))) {
        http_response_code(403);
        exit('Откройте страницу заново и повторите действие.');
    }
}

function input(string $key, int $max = 200): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
}

function param(string $key, int $max = 200): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
}

function redirect(string $path, int $status = 303): never
{
    header('Location: ' . $path, true, $status);
    exit;
}

function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

function phone(string $raw): string
{
    $digits = preg_replace('/\D/', '', $raw);
    if (strlen($digits) === 10) {
        $digits = '7' . $digits;
    }
    if (!preg_match('/^[78][0-9]{10}$/D', $digits)) {
        return '';
    }
    return '+7' . substr($digits, 1);
}

function local_date(string $utc): string
{
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Europe/Moscow'))->format('d.m.Y H:i');
}

function label(string $key, string $text, string $type = 'text', string $value = '', bool $required = true): string
{
    return '<label>' . e($text) . '<input name="' . e($key) . '" type="' . e($type) . '" value="' . e($value) . '"' .
        ($required ? ' required' : '') . ($type === 'tel' ? ' autocomplete="tel" maxlength="24"' : '') . '></label>';
}

function options(array $choices, string|int $selected = ''): string
{
    $html = '';
    foreach ($choices as $key => $value) {
        $html .= '<option value="' . e($key) . '"' . ((string) $key === (string) $selected ? ' selected' : '') . '>' . e($value) . '</option>';
    }
    return $html;
}

function category_names(): array
{
    return array_map(static fn(array $category): string => $category[0], CATEGORIES);
}

function product_url(array $product): string
{
    $slug = $product['slug'];
    return '/blyuda/' . (product_url_slugs()[$slug] ?? $slug) . '/';
}

function product_url_slugs(): array
{
    static $slugs;
    if ($slugs === null) {
        $placeholders = implode(', ', array_fill(0, count(PRODUCT_URL_SLUGS), '?'));
        $occupied = query("SELECT slug FROM products WHERE slug IN ($placeholders)", array_values(PRODUCT_URL_SLUGS))->fetchAll(PDO::FETCH_COLUMN);
        $slugs = array_diff(PRODUCT_URL_SLUGS, $occupied);
    }
    return $slugs;
}

function product_by_url_slug(string $slug): ?array
{
    $original = array_search($slug, product_url_slugs(), true);
    return row('SELECT * FROM products WHERE slug = ?', [$original === false ? $slug : $original]);
}

function product_image(array $product): string
{
    return $product['image'] !== '' ? '/assets/' . $product['image'] . '.webp' : '';
}

function audit(string $actor, string $action, string $details): void
{
    query('INSERT INTO audit(actor, action, details) VALUES (?, ?, ?)', [$actor, $action, $details]);
}

function payment_config(): array
{
    $settings = settings();
    return [
        'shop' => $settings['payment_shop'] ?? config('payment_shop'),
        'secret' => $settings['payment_secret'] ?? config('payment_secret'),
        'vat' => (int) ($settings['receipt_vat_code'] ?? config('receipt_vat_code')),
    ];
}

function payment_ready(): bool
{
    $payment = payment_config();
    return $payment['shop'] !== '' && $payment['secret'] !== '' && $payment['vat'] > 0;
}

function payment_methods(): array
{
    $methods = ['cash' => 'Наличными при получении'];
    if (payment_ready()) {
        $settings = settings();
        if (($settings['payment_card'] ?? '1') === '1') {
            $methods['card'] = 'Картой онлайн';
        }
        if (($settings['payment_sbp'] ?? '0') === '1') {
            $methods['sbp'] = 'Через СБП';
        }
    }
    return $methods;
}
