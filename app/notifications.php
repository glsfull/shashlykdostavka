<?php
declare(strict_types=1);

require_once __DIR__ . '/orders.php';

function notification_content(array $event): ?array
{
    $id = (int) $event['reference'];
    if ($event['event'] === 'inquiry') {
        $inquiry = row('SELECT type FROM inquiries WHERE id = ?', [$id]);
        if (!$inquiry) {
            return null;
        }
        $title = match ($inquiry['type']) {
            'review' => 'Новый отзыв', 'callback' => 'Заявка на звонок', default => 'Новое обращение',
        };
        return [$title . ' №' . $id, origin('/admin/inquiries/')];
    }
    $order = row('SELECT id, status, payment_method, payment_status FROM orders WHERE id = ?', [$id]);
    if (!$order) {
        return null;
    }
    return [
        $event['event'] === 'order' ? 'Новый заказ №' . $id : 'Заказ №' . $id . ' · ' . STATUS[$order['status']] . ' · ' . payment_label($order),
        origin('/admin/orders/?id=' . $id),
    ];
}

function deliver_notification(string $channel, string $title, string $url, array $settings): bool
{
    if ($channel === 'email') {
        $email = $settings['email'] ?? config('email');
        $sender = config('sender');
        return filter_var($email, FILTER_VALIDATE_EMAIL) && filter_var($sender, FILTER_VALIDATE_EMAIL)
            && mail($email, '=?UTF-8?B?' . base64_encode($title) . '?=', $title . "\r\n" . $url,
                ['From' => $sender, 'Content-Type' => 'text/plain; charset=UTF-8']);
    }
    $curl = curl_init('https://api.telegram.org/bot' . $settings['telegram_bot'] . '/sendMessage');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['chat_id' => $settings['telegram_chat'], 'text' => $title . "\n" . $url]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
    ]);
    $response = curl_exec($curl);
    return curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200 && is_string($response) && !empty(json_decode($response, true)['ok']);
}

function process_notifications(callable $deliver): int
{
    db();
    $lock = fopen(dirname(config('database')) . '/notifications.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return 0;
    }
    try {
        $settings = settings();
        $enabled = ['email' => (bool) ($settings['email'] ?? config('email')), 'telegram' => !empty($settings['telegram_bot']) && !empty($settings['telegram_chat'])];
        $events = rows('SELECT * FROM outbox WHERE sent IS NULL AND (channel = ? OR channel = ?) AND next_at <= ? ORDER BY next_at, id LIMIT 20', [
            $enabled['email'] ? 'email' : '', $enabled['telegram'] ? 'telegram' : '', time(),
        ]);
        $sent = 0;
        foreach ($events as $event) {
            $content = notification_content($event);
            if (!$content || $deliver($event['channel'], $content[0], $content[1], $settings)) {
                query('UPDATE outbox SET sent = CURRENT_TIMESTAMP WHERE id = ?', [$event['id']]);
                $sent++;
                continue;
            }
            $delay = min(3600, 60 * (2 ** min(6, $event['attempts'])));
            query('UPDATE outbox SET attempts = attempts + 1, next_at = ? WHERE id = ?', [time() + $delay, $event['id']]);
        }
        query('DELETE FROM rate_limits WHERE bucket < ?', [time() - 172800]);
        query("DELETE FROM outbox WHERE sent < date('now', '-30 days')");
        return $sent;
    } finally {
        fclose($lock);
    }
}
