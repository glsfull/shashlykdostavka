<?php
declare(strict_types=1);

require_once __DIR__ . '/orders.php';

function sms_login_enabled(array $settings): bool
{
    return !empty($settings['captcha_sitekey']) && !empty($settings['captcha_secret']) && !empty($settings['sms_secret']);
}

function customer_post_json(string $endpoint, array $fields): array
{
    $request = curl_init($endpoint);
    curl_setopt_array($request, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
    ]);
    $body = curl_exec($request);
    return is_string($body) && curl_getinfo($request, CURLINFO_RESPONSE_CODE) === 200
        ? (json_decode($body, true) ?: []) : [];
}

function request_customer_code(string $number, string $captcha, array $settings, ?callable $post = null): void
{
    if ($number === '' || $captcha === '' || !sms_login_enabled($settings)) {
        throw new DomainException('Укажите телефон и пройдите проверку.');
    }
    if (time() - ($_SESSION['sms_request_at'] ?? 0) < 60) {
        throw new DomainException('Запросить новый код можно через минуту.');
    }
    rate_limit('captcha', 12, 600);
    $post ??= customer_post_json(...);
    $verification = $post('https://smartcaptcha.cloud.yandex.ru/validate', [
        'secret' => $settings['captcha_secret'], 'token' => $captcha,
    ]);
    if (($verification['status'] ?? '') !== 'ok' || ($verification['host'] ?? '') !== parse_url(origin(), PHP_URL_HOST)) {
        throw new DomainException('Проверка не пройдена. Попробуйте ещё раз.');
    }
    rate_limit('sms-ip', 6, 600);
    rate_limit('sms-number', 4, 3600, $number, false);
    rate_limit('sms-site', 100, 3600, '', false);
    $code = (string) random_int(100000, 999999);
    $message = [
        'apikey' => $settings['sms_secret'], 'phones' => substr($number, 1),
        'mes' => 'Шашлык доставка. Код входа: ' . $code, 'fmt' => 3, 'charset' => 'utf-8',
    ];
    if (!empty($settings['sms_sender'])) {
        $message['sender'] = $settings['sms_sender'];
    }
    $_SESSION['sms_request_at'] = time();
    $response = $post('https://smsc.ru/sys/send.php', $message);
    if (empty($response['id']) || isset($response['error'])) {
        throw new DomainException('СМС сейчас недоступна. Повторите запрос позже.');
    }
    $_SESSION['sms_challenge'] = [
        'number' => $number, 'hash' => hash_hmac('sha256', $code, $_SESSION['csrf']),
        'expires' => time() + 300, 'attempts' => 5,
    ];
}

function verify_customer_code(string $code): void
{
    $challenge = $_SESSION['sms_challenge'] ?? null;
    if (!$challenge || $challenge['expires'] <= time()) {
        unset($_SESSION['sms_challenge']);
        throw new DomainException('Срок кода истёк. Запросите новый.');
    }
    if (!hash_equals($challenge['hash'], hash_hmac('sha256', $code, $_SESSION['csrf']))) {
        if (--$_SESSION['sms_challenge']['attempts'] <= 0) {
            unset($_SESSION['sms_challenge']);
            throw new DomainException('Лимит попыток исчерпан. Запросите новый код.');
        }
        throw new DomainException('Неверный код.');
    }
    unset($_SESSION['sms_challenge']);
    session_regenerate_id(true);
    $_SESSION['csrf'] = token();
    $_SESSION['customer'] = ['number' => $challenge['number'], 'expires' => time() + 43200];
}

function customer_phone(): string
{
    return ($_SESSION['customer']['expires'] ?? 0) > time() ? $_SESSION['customer']['number'] : '';
}

function customer_route(string $path): never
{
    try {
        switch ($path) {
            case '/kabinet/sms/':
                if (input('consent') !== '1') {
                    throw new DomainException('Подтвердите согласие на обработку номера телефона.');
                }
                request_customer_code(phone(input('phone', 24)), input('smart-token', 8192), settings());
                flash('Код отправлен. Он действует пять минут.');
                break;
            case '/kabinet/vhod/':
                rate_limit('sms-verify', 20, 600);
                verify_customer_code(input('code', 12));
                break;
            case '/kabinet/vyhod/':
                unset($_SESSION['customer'], $_SESSION['sms_challenge'], $_SESSION['recent_orders'], $_SESSION['checkout_draft']);
                session_regenerate_id(true);
                $_SESSION['csrf'] = token();
                break;
            default:
                http_response_code(404);
                exit;
        }
    } catch (DomainException $error) {
        flash($error->getMessage());
    }
    redirect('/kabinet/');
}

function customer_orders(string $number, int $before): array
{
    if ($number !== '') {
        $sql = 'SELECT id, token, status, total, created FROM orders WHERE customer_phone = ?';
        return $before > 0
            ? rows($sql . ' AND id < ? ORDER BY id DESC LIMIT 21', [$number, $before])
            : rows($sql . ' ORDER BY id DESC LIMIT 21', [$number]);
    }
    $recent = array_column($_SESSION['recent_orders'] ?? [], 'token');
    return $recent ? rows('SELECT id, token, status, total, created FROM orders WHERE token IN ('
        . implode(',', array_fill(0, count($recent), '?')) . ') ORDER BY id DESC', $recent) : [];
}
