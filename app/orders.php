<?php
declare(strict_types=1);

require_once __DIR__ . '/core.php';

function rate_limit(string $purpose, int $max, int $seconds, string $scope = '', bool $perIp = true): void
{
    $ip = $perIp ? ($_SERVER['REMOTE_ADDR'] ?? '') : '';
    $key = hash('sha256', $purpose . '|' . $ip . '|' . $scope);
    $bucket = intdiv(time(), $seconds) * $seconds;
    $hits = query('INSERT INTO rate_limits(key, bucket) VALUES (?, ?) ON CONFLICT(key, bucket) DO UPDATE SET hits = hits + 1 RETURNING hits', [$key, $bucket])->fetchColumn();
    if ($hits > $max) {
        http_response_code(429);
        header('Retry-After: ' . $seconds);
        exit('Слишком много попыток. Попробуйте позже.');
    }
}

function basket(): array
{
    $basket = [];
    foreach ($_SESSION['basket'] ?? [] as $id => $quantity) {
        $product = row('SELECT * FROM products WHERE id = ?', [$id]);
        if ($product) {
            $basket[] = $product + ['quantity' => $quantity];
        }
    }
    return $basket;
}

function basket_total(array $basket): int
{
    return array_sum(array_map(static fn(array $item): int => $item['price'] * $item['quantity'], $basket));
}

const ADDRESS_FIELDS = [
    'address' => ['Город и улица', 250, true], 'house' => ['Дом / корпус', 50, true],
    'apartment' => ['Квартира или офис', 40, false], 'entrance' => ['Подъезд', 40, false],
    'floor' => ['Этаж', 40, false], 'intercom' => ['Код домофона', 40, false],
];

function delivery_address_fields(array $values, bool $requireAddress = false): string
{
    $html = '';
    foreach (ADDRESS_FIELDS as $key => [$title, , $required]) {
        $html .= label($key, $title, 'text', $values[$key] ?? '', $requireAddress && $required);
    }
    return $html;
}

function checkout_draft(): array
{
    $draft = [
        'phone' => input('phone', 24), 'zone' => (int) input('zone'), 'comment' => input('comment', 400),
        'payment' => input('payment'), 'promo' => input('promo', 20),
    ];
    foreach (ADDRESS_FIELDS as $key => [, $length]) {
        $draft[$key] = input($key, $length);
    }
    return $draft;
}

function order_address(array $order): string
{
    $parts = [$order['address']];
    foreach (['house' => 'д. ', 'apartment' => 'кв./оф. ', 'entrance' => 'подъезд ', 'floor' => 'этаж ', 'intercom' => 'домофон '] as $key => $prefix) {
        if ($order[$key] !== '') {
            $parts[] = $prefix . $order[$key];
        }
    }
    return implode(', ', array_filter($parts));
}

function enqueue(string $event, int $id): void
{
    foreach (['email', 'telegram'] as $channel) {
        query('INSERT INTO outbox(event, reference, channel) VALUES (?, ?, ?)', [$event, $id, $channel]);
    }
}

function submit_order(string $requestKey): array
{
    if (!orders_enabled()) {
        throw new DomainException('Оформление на сайте откроется после запуска. Для заказа позвоните нам.');
    }
    $name = input('name', 100);
    $draft = checkout_draft();
    $phone = phone($draft['phone']);
    $payment = $draft['payment'];
    $quick = input('mode') === 'quick';
    if ($phone === '' || input('consent') !== '1' || input('website') !== '' || ($quick && $name === '')) {
        throw new DomainException($quick ? 'Укажите имя и телефон и подтвердите согласие.' : 'Укажите телефон и подтвердите согласие.');
    }
    db()->exec('BEGIN IMMEDIATE');
    try {
        $previous = row('SELECT * FROM orders WHERE request_key = ?', [$requestKey]);
        if ($previous) {
            db()->exec('COMMIT');
            return $previous;
        }
        if (!isset(payment_methods()[$payment]) || ($quick && $payment !== 'cash')) {
            throw new DomainException('Выберите доступный способ оплаты.');
        }
        $items = $quick
            ? rows('SELECT *, 1 AS quantity FROM products WHERE id = ? AND available = 1', [(int) input('product')])
            : basket();
        if (!$items || in_array(0, array_column($items, 'available'), true)) {
            throw new DomainException('Одно из блюд закончилось или корзина пуста.');
        }
        $zone = row('SELECT * FROM zones WHERE id = ? AND available = 1', [$draft['zone']]);
        $subtotal = basket_total($items);
        if (!$quick && (!$zone || $draft['address'] === '' || $draft['house'] === '' || $subtotal < $zone['minimum'])) {
            throw new DomainException('Укажите город, улицу, дом и зону. Минимальная сумма указана рядом с зоной доставки.');
        }
        $fee = $zone ? (int) $zone['fee'] : 0;
        $promo = strtoupper($draft['promo']);
        $discount = 0;
        if ($promo !== '') {
            if ($promo !== PROMO) {
                throw new DomainException('Проверьте промокод.');
            }
            if (row("SELECT id FROM orders WHERE customer_phone = ? AND status <> 'cancelled' LIMIT 1", [$phone])) {
                throw new DomainException('Промокод действует на первый заказ.');
            }
            $discount = intdiv($subtotal * PROMO_PERCENT + 50, 100);
        }
        query("INSERT INTO customers(phone, name) VALUES (?, ?) ON CONFLICT(phone) DO UPDATE SET name = excluded.name WHERE excluded.name <> ''", [$phone, $name]);
        query('INSERT INTO orders(token, request_key, customer_phone, customer_name, address, zone_name, fee, total, comment, payment_method, source,
            house, apartment, entrance, floor, intercom, discount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            token(), $requestKey, $phone, $name, $draft['address'], $zone['name'] ?? '', $fee, $subtotal + $fee - $discount,
            $draft['comment'], $payment, $quick ? 'quick' : 'basket',
            $draft['house'], $draft['apartment'], $draft['entrance'], $draft['floor'], $draft['intercom'], $discount,
        ]);
        $id = (int) db()->lastInsertId();
        foreach ($items as $item) {
            query('INSERT INTO order_items(order_id, product_id, name, price, quantity) VALUES (?, ?, ?, ?, ?)', [
                $id, $item['id'], $item['name'], $item['price'], $item['quantity'],
            ]);
        }
        enqueue('order', $id);
        $order = row('SELECT * FROM orders WHERE id = ?', [$id]);
        db()->exec('COMMIT');
        return $order;
    } catch (Throwable $error) {
        db()->exec('ROLLBACK');
        throw $error;
    }
}

function submit_inquiry(): void
{
    $type = input('type');
    $name = input('name', 100);
    $phone = phone(input('phone', 24));
    $comment = input('comment', 1500);
    if (!orders_enabled() || !in_array($type, ['callback', 'message', 'review'], true)
        || $name === '' || ($type !== 'review' && $phone === '') || ($type !== 'callback' && $comment === '')
        || input('consent') !== '1' || input('website') !== '') {
        throw new DomainException('Проверьте поля и согласие. При необходимости позвоните нам.');
    }
    db()->beginTransaction();
    try {
        query('INSERT INTO inquiries(type, name, phone, comment) VALUES (?, ?, ?, ?)', [$type, $name, $phone, $comment]);
        enqueue('inquiry', (int) db()->lastInsertId());
        db()->commit();
    } catch (Throwable $error) {
        db()->rollBack();
        throw $error;
    }
}

function provider_request(string $route, ?array $payload = null, string $requestKey = ''): array
{
    $credentials = payment_config();
    $request = curl_init('https://api.yookassa.ru/v3/' . $route);
    curl_setopt_array($request, [
        CURLOPT_USERPWD => $credentials['shop'] . ':' . $credentials['secret'],
        CURLOPT_USERAGENT => 'ShashlykDostavka/1.0',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
    ]);
    if ($payload !== null) {
        curl_setopt_array($request, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Idempotence-Key: ' . $requestKey],
        ]);
    }
    $data = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    if ($status < 200 || $status >= 300 || !is_string($data)) {
        throw new RuntimeException('Платёжный API: HTTP ' . (int) $status);
    }
    return json_decode($data, true, 64, JSON_THROW_ON_ERROR);
}

function payment_amount(int $kopeks): array
{
    return ['value' => sprintf('%d.%02d', intdiv($kopeks, 100), $kopeks % 100), 'currency' => 'RUB'];
}

function payment_receipt(array $order): array
{
    $items = rows('SELECT name, quantity, price FROM order_items WHERE order_id = ? ORDER BY product_id', [$order['id']]);
    $vat = payment_config()['vat'];
    $receipt = [];
    $subtotal = basket_total($items);
    $discount = $order['discount'] * 100;
    $running = 0;
    $allocated = 0;
    foreach ($items as $item) {
        $running += $item['price'] * $item['quantity'];
        $target = intdiv($discount * $running, $subtotal);
        $net = $item['price'] * $item['quantity'] * 100 - ($target - $allocated);
        $allocated = $target;
        $unit = intdiv($net, $item['quantity']);
        $remainder = $net % $item['quantity'];
        $line = [
            'description' => $item['name'], 'vat_code' => $vat,
            'payment_mode' => 'full_payment', 'payment_subject' => 'commodity',
        ];
        $receipt[] = $line + ['quantity' => $item['quantity'] - $remainder, 'amount' => payment_amount($unit)];
        if ($remainder) {
            $receipt[] = $line + ['quantity' => $remainder, 'amount' => payment_amount($unit + 1)];
        }
    }
    if ($order['fee']) {
        $receipt[] = ['description' => 'Доставка', 'quantity' => 1, 'amount' => payment_amount($order['fee'] * 100),
            'vat_code' => $vat, 'payment_mode' => 'full_payment', 'payment_subject' => 'service'];
    }
    return $receipt;
}

function payment_link(array $order, ?callable $provider = null): string
{
    if ((!payment_ready() && $provider === null) || $order['payment_method'] === 'cash' || $order['status'] === 'cancelled'
        || $order['payment_status'] !== 'pending') {
        return '';
    }
    if ($order['provider_id']) {
        return $order['checkout_url'] ?? '';
    }
    // The provider retains idempotence keys for 24 hours.
    if (strtotime($order['created'] . ' UTC') < time() - 23 * 3600) {
        return '';
    }
    $provider ??= provider_request(...);
    $payload = [
        'amount' => payment_amount($order['total'] * 100),
        'capture' => true,
        'confirmation' => ['type' => 'redirect', 'return_url' => origin('/zakaz/' . $order['token'] . '/')],
        'description' => 'Заказ №' . $order['id'],
        'metadata' => ['order' => (string) $order['id']],
        'receipt' => ['customer' => ['phone' => substr($order['customer_phone'], 1)], 'items' => payment_receipt($order)],
    ];
    $method = ['card' => 'bank_card', 'sbp' => 'sbp'][$order['payment_method']] ?? '';
    if ($method !== '') {
        $payload['payment_method_data'] = ['type' => $method];
    }
    $payment = $provider('payments', $payload, $order['request_key']);
    $url = $payment['confirmation']['confirmation_url'] ?? '';
    if (!is_string($url) || !preg_match('~^https://(?:[a-z0-9-]+\.)*(?:yookassa|yoomoney)\.ru/~i', $url)
        || !preg_match('/^[a-z0-9-]{36}$/D', $payment['id'] ?? '')) {
        throw new RuntimeException('Не получена ссылка на оплату');
    }
    query('UPDATE orders SET provider_id = ?, checkout_url = ? WHERE id = ? AND provider_id IS NULL', [$payment['id'], $url, $order['id']]);
    return $url;
}

function payment_event(): void
{
    if (!payment_ready()) {
        http_response_code(404);
        return;
    }
    rate_limit('payment-webhook', 240, 60);
    $event = json_decode((string) file_get_contents('php://input', false, null, 0, 16384), true);
    $providerId = $event['object']['id'] ?? '';
    if (!is_string($providerId) || !preg_match('/^[a-z0-9-]{36}$/D', $providerId)) {
        http_response_code(400);
        return;
    }
    $order = row("SELECT * FROM orders WHERE provider_id = ? AND payment_method <> 'cash'", [$providerId]);
    if (!$order) {
        return;
    }
    if (!reconcile_payment($order, provider_request('payments/' . $providerId))) {
        http_response_code(409);
    }
}

function reconcile_payment(array $order, array $payment): bool
{
    if (($payment['id'] ?? '') !== $order['provider_id'] || ($payment['metadata']['order'] ?? '') !== (string) $order['id']
        || ($payment['amount']['currency'] ?? '') !== 'RUB' || ($payment['amount']['value'] ?? '') !== $order['total'] . '.00') {
        return false;
    }
    $status = match ($payment['status'] ?? '') {
        'succeeded' => !empty($payment['paid']) ? 'paid' : '',
        'canceled' => 'failed',
        default => '',
    };
    if ($status !== '') {
        db()->beginTransaction();
        try {
            $changed = query("UPDATE orders SET payment_status = ? WHERE id = ? AND payment_status = 'pending'", [$status, $order['id']]);
            if ($changed->rowCount()) {
                audit('payment', $status, 'order #' . $order['id']);
                enqueue('status', (int) $order['id']);
            }
            db()->commit();
        } catch (Throwable $error) {
            db()->rollBack();
            throw $error;
        }
    }
    return true;
}

function payment_label(array $order): string
{
    return match ($order['payment_status']) {
        'paid' => 'Оплачено',
        'failed' => 'Отклонено',
        default => match ($order['payment_method']) {
            'card' => 'Ожидает оплаты картой', 'sbp' => 'Ожидает оплаты через СБП', 'online' => 'Ожидает онлайн-оплаты',
            default => 'При получении',
        },
    };
}
