<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/pages.php';
require dirname(__DIR__) . '/app/admin.php';
require dirname(__DIR__) . '/app/notifications.php';

function check(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException($test);
    }
}

final class Browser
{
    private CurlHandle $handle;

    public function __construct()
    {
        $this->handle = curl_init();
        curl_setopt_array($this->handle, [
            CURLOPT_COOKIEFILE => '', CURLOPT_HEADER => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8,
        ]);
    }

    public function request(string $path, int $status = 200, ?array $form = null): array
    {
        curl_setopt($this->handle, CURLOPT_URL, origin($path));
        if ($form !== null) {
            curl_setopt($this->handle, CURLOPT_POST, true);
            curl_setopt($this->handle, CURLOPT_POSTFIELDS, http_build_query($form));
        } else {
            curl_setopt($this->handle, CURLOPT_HTTPGET, true);
        }
        $response = curl_exec($this->handle);
        check(is_string($response) && curl_getinfo($this->handle, CURLINFO_RESPONSE_CODE) === $status,
            $path . ': expected ' . $status . ', got ' . curl_getinfo($this->handle, CURLINFO_RESPONSE_CODE));
        $size = curl_getinfo($this->handle, CURLINFO_HEADER_SIZE);
        return [substr($response, $size), substr($response, 0, $size)];
    }

    public function sessionId(): string
    {
        foreach (curl_getinfo($this->handle, CURLINFO_COOKIELIST) as $cookie) {
            $fields = explode("\t", $cookie);
            if ($fields[5] === 'shashlyk_session') {
                return $fields[6];
            }
        }
        throw new RuntimeException('Session cookie not found');
    }
}

function field(string $body, string $name): string
{
    check((bool) preg_match('/name="' . $name . '" value="([^"]+)"/', $body, $parts), 'Missing field: ' . $name);
    return html_entity_decode($parts[1], ENT_QUOTES, 'UTF-8');
}

$password = 'Integration-test-only-934';
set_account('test.admin', $password, 'admin', 'test');
set_account('test.manager', $password, 'manager', 'test');
$buyer = new Browser();
query("INSERT INTO settings (name, value) VALUES ('metrika', '12345678')");
[$home] = $buyer->request('/');
check(str_contains($home, 'FAQPage') && str_contains($home, 'Доставляем по Москве?'), 'Home and FAQ');
check(str_contains($buyer->request('/robots.txt')[0], 'Sitemap:'), 'Launch robots');
[$sitemap] = $buyer->request('/sitemap.xml');
$links = simplexml_load_string($sitemap);
check($links instanceof SimpleXMLElement && count($links->url) === 35, 'Sitemap completeness');
foreach ($links->url as $link) {
    $url = parse_url((string) $link->loc, PHP_URL_PATH);
    [$body] = $buyer->request($url);
    check(substr_count($body, '<h1>') === 1 && str_contains($body, 'name="description"')
        && str_contains($body, 'rel="canonical"'), 'Public metadata ' . $url);
}
$buyer->request('/unknown-page/', 404);
$buyer->request('/menu', 301);
$buyer->request('/payment/webhook/', 404, []);
[$filtered] = $buyer->request('/menu/?marinade=lemon&meat=kuritsa');
check(str_contains($filtered, 'Куриный шашлык на лимоне') && !str_contains($filtered, 'Шашлык из свинины на лимоне')
    && str_contains($filtered, 'noindex,follow'), 'Filters');
[$product, $productHeaders] = $buyer->request('/blyuda/mangal-set/');
check(str_contains($product, '"@type":"Product"') && str_contains($product, '"price":2490'), 'Product structured data');
check(str_contains($product, 'src="https://cdn.jsdelivr.net/gh/glsfull/shashlykdostavka@' . getenv('SHASHLYK_MENU_CDN_REVISION') . '/public/assets/set.webp"')
    && str_contains($product, 'data-local-src="/assets/set.webp"')
    && preg_match('~img-src [^;]*https://cdn\.jsdelivr\.net;~', $productHeaders)
    && str_starts_with($buyer->request('/assets/set.webp')[0], 'RIFF'), 'Pinned menu photo and local copy');
$csrf = field($product, 'csrf');
$buyer->request('/basket/add/', 403, ['product' => 1]);
$buyer->request('/basket/add/', 303, ['csrf' => $csrf, 'product' => 1]);
[$basket] = $buyer->request('/korzina/');
check(str_contains($basket, '2 490 ₽'), 'Cart subtotal');
$form = [
    'key' => field($basket, 'key'), 'csrf' => $csrf, 'name' => '=2+2', 'phone' => '79990000001', 'zone' => 1,
    'address' => 'Тестовый адрес QA', 'payment' => 'cash', 'consent' => '1',
];
[, $accepted] = $buyer->request('/checkout/', 303, $form);
[, $replayed] = $buyer->request('/checkout/', 303, $form);
$receipt = '/zakaz/gotovo/1/';
check(str_contains($accepted, $receipt) && str_contains($replayed, $receipt)
    && (int) query('SELECT COUNT(*) FROM orders')->fetchColumn() === 1, 'Idempotent checkout');
[$confirmation] = $buyer->request($receipt);
check(str_contains($confirmation, 'data-commerce=') && str_contains($confirmation, '&quot;purchase&quot;')
    && !str_contains($confirmation, $form['address']), 'Order purchase on confirmation page');
check(!str_contains($buyer->request($receipt)[0], 'data-commerce='), 'Purchase event is emitted once');
(new Browser())->request($receipt, 404);
[, $permalink] = $buyer->request('/zakaz/ssylka/', 303, ['csrf' => field($confirmation, 'csrf'), 'order' => field($confirmation, 'order')]);
check((bool) preg_match('~Location: (/zakaz/([a-f0-9]{48})/)~i', $permalink, $parts)
    && !str_contains($confirmation, $parts[2]), 'Tracking token absent on analytics-enabled receipt');
$tracking = $parts[1];
[$body] = $buyer->request($tracking);
check(str_contains($body, 'Новый') && str_contains($body, '2 880 ₽') && !str_contains($body, $form['address'])
    && !str_contains($body, 'data-metrika='), 'Checkout total and private tracking page');

$buyer->request('/checkout/', 303, [
    'key' => field($product, 'key'), 'csrf' => $csrf, 'name' => 'Быстрый', 'phone' => '79990000002',
    'payment' => 'cash', 'product' => '1', 'consent' => '1', 'mode' => 'quick',
]);
$buyer->request('/inquiry/', 303, ['csrf' => $csrf, 'type' => 'review', 'name' => '<b>QA</b>', 'comment' => '<script>QA</script>', 'consent' => '1']);
check(!str_contains($buyer->request('/otzyvy/')[0], 'QA'), 'Unmoderated review is private');
$buyer->request('/crm/export/', 303);

$manager = new Browser();
[$login] = $manager->request('/crm/login/');
$manager->request('/crm/login/', 303, ['csrf' => field($login, 'csrf'), 'username' => 'test.manager', 'password' => $password]);
$manager->request('/crm/export/', 403);
$manager->request('/crm/settings/', 403);
[$orderList] = $manager->request('/crm/orders/?q=' . rawurlencode('БЫСТРЫЙ'));
check(str_contains($orderList, '№ 2') && !str_contains($orderList, '№ 1'), 'Case-insensitive order search');
[$order] = $manager->request('/crm/orders/?id=1');
$managerCsrf = field($order, 'csrf');
$update = ['id' => 1, 'csrf' => $managerCsrf, 'address' => $form['address'], 'comment' => 'Проверка', 'old_status' => 'new'];
$manager->request('/crm/orders/', 303, $update + ['status' => 'delivered']);
check(str_contains($buyer->request($tracking)[0], 'Новый'), 'Invalid transition rejected');
$manager->request('/crm/orders/', 303, $update + ['status' => 'confirmed']);
check(str_contains($buyer->request($tracking)[0], 'Подтверждён'), 'CRM status reflected for buyer');
$manager->request('/crm/inquiries/', 303, ['csrf' => $managerCsrf, 'id' => 1, 'approved' => 1]);
check(str_contains($buyer->request('/otzyvy/')[0], '&lt;script&gt;QA&lt;/script&gt;'), 'Moderation and XSS escaping');
$manager->request('/crm/clients/', 303, ['csrf' => $managerCsrf, 'id' => 1]);
check((int) query("SELECT COUNT(*) FROM orders WHERE source = 'repeat'")->fetchColumn() === 1, 'Repeat order');

$admin = new Browser();
[$login] = $admin->request('/crm/login/');
$admin->request('/crm/login/', 303, ['csrf' => field($login, 'csrf'), 'username' => 'test.admin', 'password' => $password]);
[$dashboard] = $admin->request('/crm/');
check(str_contains($dashboard, 'Популярные блюда') && str_contains($dashboard, 'сессий'), 'Dashboard');
preg_match('~href="(/assets/vendor/tabler-[^"]+\.css)"~', $dashboard, $theme);
check(isset($theme[1]) && str_contains($admin->request($theme[1])[0], '.row-cards{'), 'CRM theme loads');
[$csv, $headers] = $admin->request('/crm/export/?status=confirmed');
check(str_contains($headers, 'text/csv') && str_contains($csv, "'=2+2") && str_contains($csv, 'Тестовый адрес QA'), 'CSV export / formula protection');
$adminCsrf = field($dashboard, 'csrf');
$admin->request('/crm/settings/', 303, [
    'csrf' => $adminCsrf, 'yandex_badge' => '<iframe src="https://yandex.ru/sprav/widget/rating-badge/123456789?type=rating"></iframe>',
    'metrika' => '<script>ym(12345678, "init", {});</script>', 'ga' => 'G-QA001ME',
]);
[$body] = $buyer->request('/');
check(str_contains($body, 'data-metrika="12345678"') && str_contains($body, 'rating-badge/123456789?type=rating'), 'Allowlisted review badge and analytics');
check(!str_contains($buyer->request($tracking)[0], 'data-metrika'), 'Analytics excluded on private URL');
$admin->request('/crm/products/', 303, [
    'csrf' => $adminCsrf, 'id' => 1, 'name' => 'Тестовый сет', 'category' => 'sety', 'meat' => 'assorti', 'marinade' => 'mix',
    'weight' => '1 200 г', 'price' => '2390', 'image' => 'set', 'description' => 'Описание', 'available' => '',
]);
check(str_contains($buyer->request('/blyuda/mangal-set/')[0], 'OutOfStock'), 'Stop-list updates storefront');
check(str_contains($admin->request('/crm/orders/?id=1')[0], 'Большой мангал'), 'Existing order snapshot survives product edit');

$messages = [];
$count = process_notifications(static function (string $channel, string $title, string $url) use (&$messages): bool {
    $messages[] = [$channel, $title, $url];
    return !str_contains($title, 'Новый отзыв');
});
check(count($messages) === 5 && $count === 4 && (int) query('SELECT COUNT(*) FROM outbox WHERE attempts = 1')->fetchColumn() === 1,
    'Notification payloads, retry and delivery recording');
check(process_notifications(static fn(): bool => true) === 0, 'No immediate duplicate notifications');

query("UPDATE orders SET payment_method = 'online' WHERE id = 2");
$unpaid = row('SELECT * FROM orders WHERE id = 2');
$paymentRef = '10101010-2222-3333-4444-555555555555';
$confirmation = 'https://yoomoney.ru/api-pages/v2/payment-confirm/epl?orderId=' . $paymentRef;
$link = payment_link($unpaid, static function (string $path, array $payload, string $key) use ($paymentRef, $confirmation, $unpaid): array {
    check($path === 'payments' && $payload['amount']['value'] === '2490.00' && $key === $unpaid['request_key'], 'Payment request uses recorded amount and idempotence key');
    return ['id' => $paymentRef, 'confirmation' => ['confirmation_url' => $confirmation]];
});
check($link === $confirmation, 'Documented YooKassa payment page');
$pending = row('SELECT * FROM orders WHERE id = 2');
check(payment_link($pending, static fn() => throw new RuntimeException('Unexpected second payment creation')) === $confirmation, 'Recorded payment link reused');
$providerResult = ['id' => $paymentRef, 'metadata' => ['order' => '2'], 'amount' => ['value' => '2490.00', 'currency' => 'RUB'], 'paid' => true, 'status' => 'succeeded'];
$badAmount = $providerResult;
$badAmount['amount']['value'] = '1.00';
check(!reconcile_payment($pending, $badAmount), 'Reject mismatched online payment');
check(reconcile_payment($pending, $providerResult) && reconcile_payment($pending, $providerResult), 'Apply confirmed payment twice safely');
check(row('SELECT payment_status FROM orders WHERE id = 2')['payment_status'] === 'paid', 'Order marked paid');
check((int) query("SELECT COUNT(*) FROM outbox WHERE event = 'status' AND reference = 2")->fetchColumn() === 2, 'Payment notification created once per channel');

$onlineTracking = '/zakaz/' . $pending['token'] . '/';
[, $returnHeaders] = $buyer->request($onlineTracking, 303);
check(str_contains($returnHeaders, 'Location: /zakaz/gotovo/2/'), 'Paid return opens clean confirmation');
[$paidReceipt] = $buyer->request('/zakaz/gotovo/2/');
check(str_contains($paidReceipt, '&quot;purchase&quot;') && !str_contains($paidReceipt, $pending['token']), 'Paid event has no tracking token');
$buyer->request($onlineTracking);

session_name('shashlyk_session');
session_id($admin->sessionId());
session_start();
$lastActivity = time() - 1790;
$_SESSION['admin_activity'] = $lastActivity;
session_write_close();
$admin->request('/crm/updates/');
session_start();
check($_SESSION['admin_activity'] === $lastActivity, 'Background polling must not extend an admin session');
$_SESSION['admin_activity'] = time() - 1810;
session_write_close();
$admin->request('/crm/updates/', 303);

echo "Acceptance checks passed.\n";
