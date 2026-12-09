<?php
declare(strict_types=1);

require_once __DIR__ . '/core.php';

function rate_limit(string $purpose, int $max, int $seconds, string $scope = ''): void
{
    $key = hash('sha256', $purpose . '|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $scope);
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

function enqueue(string $event, int $id): void
{
    foreach (['email', 'telegram'] as $channel) {
        query('INSERT INTO outbox(event, reference, channel) VALUES (?, ?, ?)', [$event, $id, $channel]);
    }
}

function submit_order(string $requestKey): array
{
    if (!config('orders_enabled')) {
        throw new DomainException('Оформление на сайте откроется после запуска. Для заказа позвоните нам.');
    }
    $name = input('name', 100);
    $phone = phone(input('phone', 24));
    $address = input('address', 250);
    $payment = input('payment');
    $quick = input('mode') === 'quick';
    if ($name === '' || $phone === '' || input('consent') !== '1' || input('website') !== '') {
        throw new DomainException('Укажите имя и телефон и подтвердите согласие.');
    }
    if (!in_array($payment, ['cash', 'online'], true) || ($payment === 'online' && (!payment_enabled() || $quick))) {
        throw new DomainException('Выберите доступный способ оплаты.');
    }
    db()->exec('BEGIN IMMEDIATE');
    try {
        $previous = row('SELECT * FROM orders WHERE request_key = ?', [$requestKey]);
        if ($previous) {
            db()->exec('COMMIT');
            return $previous;
        }
        $items = $quick
            ? rows('SELECT *, 1 AS quantity FROM products WHERE id = ? AND available = 1', [(int) input('product')])
            : basket();
        if (!$items || in_array(0, array_column($items, 'available'), true)) {
            throw new DomainException('Одно из блюд закончилось или корзина пуста.');
        }
        $zone = row('SELECT * FROM zones WHERE id = ? AND available = 1', [(int) input('zone')]);
        $subtotal = basket_total($items);
        if (!$quick && (!$zone || $address === '' || $subtotal < $zone['minimum'])) {
            throw new DomainException('Укажите адрес и зону. Минимальная сумма указана рядом с зоной доставки.');
        }
        $fee = $zone ? (int) $zone['fee'] : 0;
        query('INSERT INTO customers(phone, name) VALUES (?, ?) ON CONFLICT(phone) DO UPDATE SET name = excluded.name', [$phone, $name]);
        query('INSERT INTO orders(token, request_key, customer_phone, customer_name, address, zone_name, fee, total, comment, payment_method, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            token(), $requestKey, $phone, $name, $address, $zone['name'] ?? '', $fee, $subtotal + $fee,
            input('comment', 400), $payment, $quick ? 'quick' : 'basket',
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
    if (!config('orders_enabled') || !in_array($type, ['callback', 'message', 'review'], true)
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
    $request = curl_init('https://api.yookassa.ru/v3/' . $route);
    curl_setopt_array($request, [
        CURLOPT_USERPWD => config('payment_shop') . ':' . config('payment_secret'),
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

function payment_link(array $order, ?callable $provider = null): string
{
    if ((!payment_enabled() && $provider === null) || $order['payment_method'] !== 'online' || $order['status'] === 'cancelled'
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
    $items = rows('SELECT name, quantity, price FROM order_items WHERE order_id = ?', [$order['id']]);
    if ($order['fee']) {
        $items[] = ['name' => 'Доставка', 'quantity' => 1, 'price' => $order['fee']];
    }
    $amount = static fn(int $rub): array => ['value' => $rub . '.00', 'currency' => 'RUB'];
    $receipt = [];
    foreach ($items as $item) {
        $receipt[] = [
            'description' => $item['name'],
            'quantity' => $item['quantity'],
            'amount' => $amount($item['price']),
            'vat_code' => (int) config('receipt_vat_code'),
            'payment_mode' => 'full_payment',
            'payment_subject' => $item['name'] === 'Доставка' ? 'service' : 'commodity',
        ];
    }
    $provider ??= provider_request(...);
    $payment = $provider('payments', [
        'amount' => $amount($order['total']),
        'capture' => true,
        'confirmation' => ['type' => 'redirect', 'return_url' => origin('/zakaz/' . $order['token'] . '/')],
        'description' => 'Заказ №' . $order['id'],
        'metadata' => ['order' => (string) $order['id']],
        'receipt' => ['customer' => ['phone' => substr($order['customer_phone'], 1)], 'items' => $receipt],
    ], $order['request_key']);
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
    if (!payment_enabled()) {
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
    $order = row('SELECT * FROM orders WHERE provider_id = ? AND payment_method = ?', [$providerId, 'online']);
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
        default => $order['payment_method'] === 'online' ? 'Ожидает онлайн-оплаты' : 'При получении',
    };
}
