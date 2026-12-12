<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_views.php';

const ADMIN_SECTIONS = [
    '' => 'Обзор', 'orders/' => 'Заказы', 'clients/' => 'Клиенты', 'inquiries/' => 'Заявки и отзывы',
    'products/' => 'Меню', 'zones/' => 'Доставка', 'settings/' => 'Интеграции', 'users/' => 'Сотрудники', 'audit/' => 'Журнал',
];
const ADMIN_ONLY = ['products/', 'zones/', 'settings/', 'users/', 'audit/', 'export/'];
const IMAGES = [
    '' => 'Без фото', 'set' => 'Ассорти', 'pork' => 'Свинина', 'caucasus' => 'Шашлык по-кавказски', 'sausage' => 'Купаты',
    'lemon' => 'Лимонный маринад', 'chicken' => 'Куриный шашлык', 'lavash' => 'Лаваш', 'sauce' => 'Соус',
    'potato' => 'Картофель', 'mors' => 'Морс',
];

function admin_route(string $section, string $method): never
{
    header('X-Robots-Tag: noindex, nofollow');
    if ($method === 'POST') {
        check_csrf();
    }
    $username = $_SESSION['admin_user'] ?? '';
    $user = $username ? row('SELECT username, role FROM users WHERE username = ?', [$username]) : null;
    $now = time();
    if ($user && $now - ($_SESSION['admin_activity'] ?? 0) > 1800) {
        unset($_SESSION['admin_user']);
        session_regenerate_id(true);
        $user = null;
    }
    if (!$user) {
        if ($method === 'POST' && $section === 'login/') {
            $name = mb_strtolower(input('username', 64));
            rate_limit('login', 12, 600);
            rate_limit('login-name', 5, 600, $name);
            $account = row('SELECT * FROM users WHERE username = ?', [$name]);
            $hash = $account['password_hash'] ?? '$2y$12$4knHv6rLfqQOunIFsEBXWOtLTvZvabUSRRnZWsrSUHk3wxDGEs6/q';
            if (password_verify(input('password', 200), $hash) && $account) {
                session_regenerate_id(true);
                $_SESSION['csrf'] = token();
                $_SESSION['admin_user'] = $name;
                $_SESSION['admin_activity'] = $now;
                audit($name, 'login', '');
                redirect('/admin/');
            }
            audit('anonymous', 'failed_login', '');
            flash('Неверные данные входа.');
            redirect('/admin/login/');
        }
        if ($section !== 'login/') {
            redirect('/admin/login/');
        }
        admin_shell('Вход в CRM', null, static function (): void {
            echo '<form method="post" action="/admin/login/" class="form panel">' . csrf_field() .
                '<label>Почта или имя пользователя<input type="text" name="username" maxlength="64" autocomplete="username" required></label>' .
                '<label>Пароль<input type="password" name="password" autocomplete="current-password" required></label>' .
                '<button class="button">Войти</button></form>';
        });
        exit;
    }
    if ($section !== 'updates/') {
        $_SESSION['admin_activity'] = $now;
    }
    if (in_array($section, ADMIN_ONLY, true) && $user['role'] !== 'admin') {
        http_response_code(403);
        exit('Этот раздел доступен администратору.');
    }
    if ($method === 'POST') {
        if ($section === 'logout/') {
            unset($_SESSION['admin_user'], $_SESSION['admin_activity']);
            session_regenerate_id(true);
            $_SESSION['csrf'] = token();
            redirect('/admin/login/');
        }
        try {
            admin_save($section, $user['username']);
            flash('Изменения сохранены.');
        } catch (DomainException $error) {
            flash($error->getMessage());
        }
        $target = in_array($section, ['orders/', 'products/', 'zones/', 'clients/'], true) ? (int) input('id') : 0;
        redirect('/admin/' . $section . ($target > 0 ? '?id=' . $target : ''));
    }
    if ($section === 'updates/') {
        header('Content-Type: application/json');
        echo json_encode(['new' => (int) query("SELECT COUNT(*) FROM orders WHERE status = 'new'")->fetchColumn()]);
        exit;
    }
    if ($section === 'export/') {
        admin_export($user['username']);
    }
    $view = match ($section) {
        '' => 'admin_dashboard',
        'orders/' => 'admin_orders',
        'clients/' => 'admin_clients',
        'inquiries/' => 'admin_inquiries',
        'products/' => 'admin_products',
        'zones/' => 'admin_zones',
        'settings/' => 'admin_settings',
        'users/' => 'admin_users',
        'audit/' => 'admin_audit',
        default => null,
    };
    if (!$view) {
        http_response_code(404);
        exit('Раздел не найден.');
    }
    admin_shell(ADMIN_SECTIONS[$section], $user, $view, $section);
    exit;
}

function admin_save(string $section, string $actor): void
{
    switch ($section) {
        case 'orders/':
            save_order($actor);
            break;
        case 'clients/':
            repeat_order($actor);
            break;
        case 'inquiries/':
            $id = (int) input('id');
            query("UPDATE inquiries SET approved = ? WHERE id = ? AND type = 'review'", [(int) (input('approved') === '1'), $id]);
            audit($actor, 'review_moderation', 'review #' . $id);
            break;
        case 'products/':
            save_product($actor);
            break;
        case 'zones/':
            save_zone($actor);
            break;
        case 'settings/':
            save_settings($actor);
            break;
        case 'users/':
            $username = mb_strtolower(input('username', 64));
            if (input('action') === 'remove') {
                if ($username === $actor) {
                    throw new DomainException('Свою учётную запись удалить нельзя.');
                }
                query('DELETE FROM users WHERE username = ?', [$username]);
                audit($actor, 'user_removed', $username);
                break;
            }
            set_account($username, input('new_password', 200), input('role'), $actor);
            break;
        default:
            http_response_code(404);
            exit('Действие не найдено.');
    }
}

function set_account(string $username, string $password, string $role, string $actor): void
{
    $username = mb_strtolower($username);
    $validName = preg_match('/^[a-z0-9._-]{3,48}$/D', $username)
        || (strlen($username) <= 64 && filter_var($username, FILTER_VALIDATE_EMAIL));
    if (!$validName || !in_array($role, ['admin', 'manager'], true)
        || strlen($password) < 14 || strlen($password) > 72
        || ($username === $actor && $role !== 'admin')) {
        throw new DomainException('Проверьте почту или имя, роль и пароль (14–72 байта). Нельзя понизить свою роль.');
    }
    query('INSERT INTO users(username, password_hash, role) VALUES (?, ?, ?) ON CONFLICT(username) DO UPDATE SET password_hash = excluded.password_hash, role = excluded.role', [
        $username, password_hash($password, PASSWORD_DEFAULT), $role,
    ]);
    audit($actor, 'user_saved', $username);
}

function save_order(string $actor): void
{
    $id = (int) input('id');
    db()->exec('BEGIN IMMEDIATE');
    try {
        $order = row('SELECT * FROM orders WHERE id = ?', [$id]);
        if (!$order) {
            throw new DomainException('Заказ не найден.');
        }
        if ($order['status'] !== input('old_status')) {
            throw new DomainException('Статус изменился. Обновите карточку.');
        }
        $status = input('status');
        if ($status !== $order['status'] && !in_array($status, NEXT_STATUS[$order['status']], true)) {
            throw new DomainException('Проверьте переход статуса.');
        }
        $statusPayment = $order['payment_status'];
        if ($order['payment_method'] === 'cash' && input('mark_paid') === '1') {
            $statusPayment = 'paid';
        }
        if ($order['payment_method'] !== 'cash' && $statusPayment !== 'paid' && !in_array($status, ['new', 'cancelled'], true)) {
            throw new DomainException('Онлайн-оплата ещё не подтверждена.');
        }
        $address = input('address', 250);
        $zoneName = $order['zone_name'];
        $fee = $order['fee'];
        $subtotal = $order['total'] - $order['fee'];
        if ($order['payment_method'] === 'cash') {
            $zone = row('SELECT * FROM zones WHERE id = ? AND available = 1', [(int) input('zone')]);
            if ($zone) {
                $zoneName = $zone['name'];
                $fee = $zone['fee'];
            }
            if (!in_array($status, ['new', 'cancelled'], true) && ($address === '' || $zoneName === '')) {
                throw new DomainException('Перед подтверждением укажите адрес и зону доставки.');
            }
        }
        query('UPDATE orders SET status = ?, address = ?, zone_name = ?, fee = ?, total = ?, comment = ?, payment_status = ?,
            house = ?, apartment = ?, entrance = ?, floor = ?, intercom = ?,
            fulfilled = CASE WHEN ? = ? THEN COALESCE(fulfilled, CURRENT_TIMESTAMP) ELSE fulfilled END WHERE id = ?', [
            $status, $address, $zoneName, $fee, $subtotal + $fee, input('comment', 400), $statusPayment,
            ...array_map(static fn(string $key): string => array_key_exists($key, $_POST) ? input($key, 50) : $order[$key],
                ['house', 'apartment', 'entrance', 'floor', 'intercom']), $status, 'delivered', $id,
        ]);
        if ($order['status'] !== $status || $order['payment_status'] !== $statusPayment) {
            enqueue('status', $id);
        }
        audit($actor, 'order_updated', 'order #' . $id . ' ' . $status);
        db()->exec('COMMIT');
    } catch (Throwable $error) {
        db()->exec('ROLLBACK');
        throw $error;
    }
}

function repeat_order(string $actor): never
{
    $id = (int) input('id');
    db()->exec('BEGIN IMMEDIATE');
    try {
        $old = row('SELECT * FROM orders WHERE id = ?', [$id]);
        $items = rows('SELECT p.id, p.name, p.price, p.available, i.quantity FROM order_items i JOIN products p ON p.id = i.product_id WHERE i.order_id = ?', [$id]);
        if (!$old || !$items || in_array(0, array_column($items, 'available'), true)) {
            throw new DomainException('Заказ не найден или одно из блюд в стоп-листе.');
        }
        $zone = row('SELECT * FROM zones WHERE name = ? AND available = 1', [$old['zone_name']]);
        $fee = $zone['fee'] ?? 0;
        query('INSERT INTO orders(token, request_key, customer_phone, customer_name, address, zone_name, fee, total, comment, payment_method, source,
            house, apartment, entrance, floor, intercom) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            token(), token(), $old['customer_phone'], $old['customer_name'], $old['address'], $zone['name'] ?? '', $fee, basket_total($items) + $fee,
            '', 'cash', 'repeat', $old['house'], $old['apartment'], $old['entrance'], $old['floor'], $old['intercom'],
        ]);
        $new = (int) db()->lastInsertId();
        foreach ($items as $item) {
            query('INSERT INTO order_items(order_id, product_id, name, price, quantity) VALUES (?, ?, ?, ?, ?)', [
                $new, $item['id'], $item['name'], $item['price'], $item['quantity'],
            ]);
        }
        enqueue('order', $new);
        audit($actor, 'order_repeated', '#' . $id . ' → #' . $new);
        db()->exec('COMMIT');
        flash('Повторный заказ создан по текущим ценам.');
        redirect('/admin/orders/?id=' . $new);
    } catch (Throwable $error) {
        db()->exec('ROLLBACK');
        throw $error;
    }
}

function save_product(string $actor): void
{
    $id = (int) input('id');
    $slug = input('slug', 80);
    $name = input('name', 130);
    $category = input('category');
    $meat = input('meat');
    $marinade = input('marinade');
    $weight = input('weight', 30);
    $price = filter_var(input('price'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99999]]);
    $image = input('image');
    $description = input('description', 600);
    $data = [$name, $category, $meat, $marinade, $weight, $price, $image, $description, (int) (input('available') === '1')];
    if ($name === '' || $weight === '' || !$price || $description === '' || !isset(CATEGORIES[$category], MEATS[$meat], MARINADES[$marinade], IMAGES[$image])) {
        throw new DomainException('Заполните карточку блюда и проверьте цену.');
    }
    $profile = null;
    if (isset($_POST['detail'])) {
        $nutrition = [];
        foreach (['energy' => 1000, 'protein' => 100, 'fat' => 100, 'carbs' => 100] as $key => $max) {
            $value = str_replace(',', '.', input($key, 12));
            if ($value !== '' && (!preg_match('/^\d{1,4}(?:\.\d{1,2})?$/D', $value) || (float) $value > $max
                || ($key === 'energy' && str_contains($value, '.')))) {
                throw new DomainException('Проверьте калорийность и БЖУ.');
            }
            $nutrition[] = $value === '' ? null : $value;
        }
        if (count(array_filter($nutrition, static fn($value): bool => $value !== null)) % 4 !== 0) {
            throw new DomainException('Укажите все значения калорийности и БЖУ или оставьте их пустыми.');
        }
        $profile = [input('detail', 4000), input('composition', 2000), ...$nutrition];
    }
    if (!$id && (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || in_array($slug, PRODUCT_URL_SLUGS, true)
        || row('SELECT id FROM products WHERE slug = ?', [$slug]))) {
        throw new DomainException('Укажите уникальный адрес латинскими буквами, цифрами и дефисами.');
    }
    db()->beginTransaction();
    try {
        if ($id) {
            query('UPDATE products SET name = ?, category = ?, meat = ?, marinade = ?, weight = ?, price = ?, image = ?, description = ?, available = ? WHERE id = ?', [...$data, $id]);
        } else {
            query('INSERT INTO products(name, category, meat, marinade, weight, price, image, description, available, slug) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$data, $slug]);
            $id = db()->lastInsertId();
        }
        if ($profile !== null) {
            query('UPDATE products SET detail = ?, composition = ?, energy = ?, protein = ?, fat = ?, carbs = ?, nutrition_custom = 1 WHERE id = ?', [...$profile, $id]);
        }
        audit($actor, 'product_saved', 'product #' . $id);
        db()->commit();
    } catch (Throwable $error) {
        db()->rollBack();
        throw $error;
    }
}

function save_zone(string $actor): void
{
    $id = (int) input('id');
    $name = input('name', 120);
    $intOptions = ['options' => ['min_range' => 0, 'max_range' => 99999]];
    $fee = filter_var(input('fee'), FILTER_VALIDATE_INT, $intOptions);
    $minimum = filter_var(input('minimum'), FILTER_VALIDATE_INT, $intOptions);
    $duplicate = row('SELECT id FROM zones WHERE name = ? AND id != ?', [$name, $id]);
    if ($name === '' || $fee === false || $minimum === false || $duplicate) {
        throw new DomainException('Укажите уникальное имя зоны, сумму и минимум.');
    }
    $data = [$name, $fee, $minimum, input('note', 400), (int) (input('available') === '1')];
    if ($id) {
        query('UPDATE zones SET name = ?, fee = ?, minimum = ?, note = ?, available = ? WHERE id = ?', [...$data, $id]);
    } else {
        query('INSERT INTO zones(name, fee, minimum, note, available) VALUES (?, ?, ?, ?, ?)', $data);
        $id = db()->lastInsertId();
    }
    audit($actor, 'zone_saved', 'zone #' . $id);
}

function save_settings(string $actor): void
{
    $data = [
        'telegram_username' => ltrim(input('telegram_username', 64), '@'),
        'telegram_chat' => input('telegram_chat', 40),
        'hours' => input('hours', 120), 'business_address' => input('business_address', 150),
        'legal_name' => input('legal_name', 600), 'yandex_map' => input('yandex_map', 350),
        'metrika' => input('metrika', 4000), 'ga' => input('ga', 4000),
    ];
    $token = input('telegram_bot', 128);
    $badge = input('yandex_badge', 3000);
    if ($data['ga'] !== '' && !preg_match('/^G-[A-Z0-9]{5,20}$/D', $data['ga'])
        && preg_match('~\bgtag\s*\(\s*[\x27"]config[\x27"]\s*,\s*[\x27"](G-[A-Z0-9]{5,20})[\x27"]~', $data['ga'], $match)) {
        $data['ga'] = $match[1];
    }
    $rules = [
        'telegram_username' => '/^[a-zA-Z0-9_]{5,32}$/D',
        'telegram_chat' => '/^-?[0-9]{1,20}$/D',
        'ga' => '/^G-[A-Z0-9]{5,20}$/D',
        'yandex_map' => '~^https://(?:yandex\.ru|yandex\.com)/maps(?:/[^[:space:]<>"\x27]*)?(?:\?[^[:space:]<>"\x27]*)?$~D',
    ];
    foreach ($rules as $name => $pattern) {
        if ($data[$name] !== '' && !preg_match($pattern, $data[$name])) {
            throw new DomainException('Проверьте значение поля ' . $name . '.');
        }
    }
    if ($data['metrika'] !== '' && !preg_match('/^[0-9]{4,16}$/D', $data['metrika'])) {
        if (!preg_match('/\bym\s*\(\s*([0-9]{4,16})\s*,\s*[\x27"]init[\x27"]/', $data['metrika'], $match)) {
            throw new DomainException('Укажите ID Метрики или вставьте код счётчика с вызовом ym(ID, "init").');
        }
        $data['metrika'] = $match[1];
    }
    if ($badge !== '' && !preg_match('~(?:^|src=["\x27])https://yandex\.ru/sprav/widget/rating-badge/([0-9]{4,24})\?type=rating(?:$|["\x27])~', $badge, $match)
        && !preg_match('/^([0-9]{4,24})$/D', $badge, $match)) {
        throw new DomainException('Вставьте официальный iframe, URL виджета или числовой ID организации.');
    }
    $data['yandex_badge'] = $badge === '' ? '' : $match[1];
    if (input('remove_bot') === '1') {
        $data['telegram_bot'] = '';
    } elseif ($token !== '') {
        if (!preg_match('/^[0-9]{5,20}:[A-Za-z0-9_-]{20,100}$/D', $token)) {
            throw new DomainException('Проверьте формат токена Telegram.');
        }
        $data['telegram_bot'] = $token;
    }
    if (input('checkout_settings') === '1') {
        $data += checkout_settings();
    }
    db()->beginTransaction();
    try {
        foreach ($data as $name => $value) {
            query('INSERT INTO settings(name, value) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value', [$name, $value]);
        }
        audit($actor, 'settings_saved', '');
        db()->commit();
    } catch (Throwable $error) {
        db()->rollBack();
        throw $error;
    }
}

function checkout_settings(): array
{
    $data = [
        'email' => input('email', 254), 'payment_shop' => input('payment_shop', 30),
        'receipt_vat_code' => input('receipt_vat_code', 2),
        'sms_sender' => input('sms_sender', 30), 'captcha_sitekey' => input('captcha_sitekey', 128),
    ];
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)
        || ($data['payment_shop'] !== '' && !preg_match('/^[0-9]{1,20}$/D', $data['payment_shop']))
        || !preg_match('/^(?:[0-9]|1[0-2])$/D', $data['receipt_vat_code'])
        || ($data['captcha_sitekey'] !== '' && !preg_match('/^[a-zA-Z0-9_-]{10,128}$/D', $data['captcha_sitekey']))) {
        throw new DomainException('Проверьте email, ID магазина ЮKassa, код НДС и ключ SmartCaptcha.');
    }
    foreach (['orders_enabled', 'indexing_enabled', 'payment_card', 'payment_sbp'] as $name) {
        $data[$name] = input($name) === '1' ? '1' : '0';
    }
    foreach (['payment_secret', 'sms_secret', 'captcha_secret'] as $name) {
        if (input('remove_' . $name) === '1') {
            $data[$name] = '';
        } elseif (input($name, 250) !== '') {
            $data[$name] = input($name, 250);
        }
    }
    return $data;
}
