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
check(str_contains($home, '−10% на первый заказ') && str_contains($home, 'Волжский бульвар')
    && str_contains($home, 'https://t.me/+79969771843') && !str_contains($home, 'motion-control'), 'Homepage follow-up');
check(str_contains($buyer->request('/robots.txt')[0], 'Sitemap:'), 'Launch robots');
[$sitemap] = $buyer->request('/sitemap.xml');
$links = simplexml_load_string($sitemap);
check($links instanceof SimpleXMLElement && count($links->url) === 35, 'Sitemap completeness');
$titles = $descriptions = [];
foreach ($links->url as $link) {
    $url = parse_url((string) $link->loc, PHP_URL_PATH);
    [$body] = $buyer->request($url);
    check(substr_count($body, '<h1>') === 1 && preg_match('~<title>(.+?)</title>~u', $body, $title)
        && preg_match('~<meta name="description" content="([^"]+)">~u', $body, $description)
        && str_contains($body, 'rel="canonical" href="' . (string) $link->loc . '"'), 'Public metadata ' . $url);
    check(!isset($titles[$title[1]]) && !isset($descriptions[$description[1]]), 'Distinct metadata ' . $url);
    $titles[$title[1]] = $descriptions[$description[1]] = true;
    if (str_starts_with($url, '/blog/') && $url !== '/blog/') {
        check(substr_count($body, '<figure class="article-figure">') >= 5
            && preg_match('/[7-9] мин чтения/u', $body), 'Illustrations and reading time ' . $url);
    }
    if (str_starts_with($url, '/blyuda/')) {
        check(str_contains($body, 'Пищевая ценность') && str_contains($body, 'Углеводы, г'), 'Dish nutrition ' . $url);
    }
}
$buyer->request('/unknown-page/', 404);
$buyer->request('/menu', 301);
$buyer->request('/payment/webhook/', 404, []);
[, $oldProduct] = $buyer->request('/blyuda/svinina-specii/?from=menu', 301);
$neckPath = '/blyuda/shashlyk-iz-svinoj-shei/';
check(str_contains($oldProduct, 'Location: ' . $neckPath . '?from=menu')
    && !str_contains($sitemap, '/blyuda/svinina-specii/') && str_contains($sitemap, $neckPath), 'Product redirect and canonical sitemap');
check(str_contains($buyer->request('/blyuda/svinina-specii', 301)[1], 'Location: ' . $neckPath), 'Single redirect from slashless legacy product URL');
[$neck] = $buyer->request($neckPath);
check(str_contains($neck, '<title>Шашлык из свиной шеи с доставкой по Москве')
    && str_contains($neck, 'name="description" content="Шашлык из свиной шеи')
    && str_contains($neck, 'rel="canonical" href="' . origin($neckPath) . '"'), 'Product has aligned title, description and canonical');
preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $neck, $structured);
$graph = array_column(json_decode($structured[1], true, flags: JSON_THROW_ON_ERROR)['@graph'], null, '@type');
$categoryUrl = '/menu/na-pripravah/';
check(($graph['Product']['url'] ?? null) === origin($neckPath)
    && ($graph['Product']['offers']['url'] ?? null) === origin($neckPath)
    && ($graph['BreadcrumbList']['itemListElement'][2]['item'] ?? null) === origin($categoryUrl)
    && str_contains($neck, 'class="breadcrumbs"') && str_contains($neck, 'href="' . $categoryUrl . '">Шашлык на приправах</a>')
    && str_contains($neck, 'class="wrapper content dish-profile"'), 'Product, breadcrumbs and full-width detail');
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
    'address' => 'Тестовый адрес QA', 'house' => '21/1', 'apartment' => '15', 'entrance' => 'Б',
    'floor' => '4', 'intercom' => '#10', 'payment' => 'cash', 'consent' => '1',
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
check(str_contains($body, 'aria-current="step">Заказ получен') && str_contains($body, '2 880 ₽') && !str_contains($body, $form['address'])
    && !str_contains($body, 'data-metrika='), 'Checkout total and private tracking page');
check(str_contains($buyer->request('/kabinet/')[0], 'Заказ №1')
    && !str_contains((new Browser())->request('/kabinet/')[0], 'Заказ №1'), 'Checkout grants device session access only');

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
check(str_contains($buyer->request($tracking)[0], 'aria-current="step">Заказ получен'), 'Invalid transition rejected');
$manager->request('/crm/orders/', 303, $update + ['status' => 'confirmed']);
check(str_contains($buyer->request($tracking)[0], 'aria-current="step">Принят'), 'CRM status reflected for buyer');
$manager->request('/crm/inquiries/', 303, ['csrf' => $managerCsrf, 'id' => 1, 'approved' => 1]);
check(str_contains($buyer->request('/otzyvy/')[0], '&lt;script&gt;QA&lt;/script&gt;'), 'Moderation and XSS escaping');
$manager->request('/crm/clients/', 303, ['csrf' => $managerCsrf, 'id' => 1]);
check((int) query("SELECT COUNT(*) FROM orders WHERE source = 'repeat'")->fetchColumn() === 1, 'Repeat order');

$admin = new Browser();
[, $gate] = $admin->request('/admin/', 303);
check(str_contains($gate, 'Location: /admin/login/') && str_contains($gate, 'X-Robots-Tag: noindex, nofollow')
    && str_contains($buyer->request('/robots.txt')[0], 'Disallow: /admin/'), 'Private admin entry point');
[$login] = $admin->request('/admin/login/');
set_account('admin@example.test', $password, 'admin', 'test');
$admin->request('/admin/login/', 303, ['csrf' => field($login, 'csrf'), 'username' => 'admin@example.test', 'password' => $password]);
[$dashboard] = $admin->request('/admin/');
check(str_contains($dashboard, 'Популярные блюда') && str_contains($dashboard, 'сессий')
    && str_contains($dashboard, 'href="/admin/orders/"'), 'Dashboard and canonical admin navigation');
preg_match('~href="(/assets/vendor/tabler-[^"]+\.css)"~', $dashboard, $theme);
check(isset($theme[1]) && str_contains($admin->request($theme[1])[0], '.row-cards{'), 'CRM theme loads');
[$csv, $headers] = $admin->request('/crm/export/?status=confirmed');
check(str_contains($headers, 'text/csv') && str_contains($csv, "'=2+2")
    && str_contains($csv, 'Тестовый адрес QA, д. 21/1, кв./оф. 15, подъезд Б, этаж 4, домофон #10'), 'CSV export / formula protection');
$adminCsrf = field($dashboard, 'csrf');
$admin->request('/crm/settings/', 303, [
    'csrf' => $adminCsrf, 'yandex_badge' => '<iframe src="https://yandex.ru/sprav/widget/rating-badge/123456789?type=rating"></iframe>',
    'metrika' => '<script>ym(12345678, "init", {});</script>', 'ga' => "<script>gtag('config', 'G-QA001ME');</script>",
]);
[$body] = $buyer->request('/');
check(str_contains($body, 'data-metrika="12345678"') && str_contains($body, 'data-ga="G-QA001ME"')
    && str_contains($body, 'rating-badge/123456789?type=rating'), 'Allowlisted review badge and analytics');
check(!str_contains($buyer->request($tracking)[0], 'data-metrika'), 'Analytics excluded on private URL');
$admin->request('/crm/products/', 303, [
    'csrf' => $adminCsrf, 'id' => 1, 'name' => 'Тестовый сет', 'category' => 'sety', 'meat' => 'assorti', 'marinade' => 'mix',
    'weight' => '1 200 г', 'price' => '2390', 'image' => 'set', 'description' => 'Описание', 'available' => '',
    'detail' => 'Подробности <script>QA</script>', 'composition' => 'Состав QA', 'energy' => '230',
    'protein' => '16,5', 'fat' => '10', 'carbs' => '5',
]);
$updatedDish = $buyer->request('/blyuda/mangal-set/')[0];
check(str_contains($updatedDish, 'OutOfStock') && str_contains($updatedDish, 'Подробности &lt;script&gt;QA&lt;/script&gt;')
    && str_contains($updatedDish, '<dd>16,5</dd>'), 'CRM dish details, stop-list and escaped content');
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

foreach (['confirmed' => 'cooking', 'cooking' => 'courier_wait', 'courier_wait' => 'delivery', 'delivery' => 'delivered'] as $from => $to) {
    $manager->request('/crm/orders/', 303, ['old_status' => $from, 'status' => $to] + $update);
    check(str_contains($buyer->request($tracking)[0], 'aria-current="step">' . CUSTOMER_STATUS[$to]), 'Customer progression ' . $to);
}

$integration = [
    'csrf' => $adminCsrf, 'checkout_settings' => '1', 'email' => 'glsfull@ya.ru', 'orders_enabled' => '1',
    'payment_shop' => '123456', 'payment_secret' => 'qa-secret-never-render', 'receipt_vat_code' => '1',
    'payment_card' => '1', 'payment_sbp' => '1', 'sms_secret' => 'qa-sms-secret',
    'captcha_sitekey' => 'ysc1_test_key', 'captcha_secret' => 'qa-captcha-secret',
];
$admin->request('/crm/settings/', 303, $integration);
check(str_contains($buyer->request('/robots.txt')[0], 'Disallow: /')
    && str_contains($buyer->request('/')[0], 'noindex,follow'), 'CRM indexing switch disables crawling and page indexing');
$admin->request('/crm/settings/', 303, ['indexing_enabled' => '1', 'payment_secret' => ''] + $integration);
[$integrationPage] = $admin->request('/crm/settings/');
check(!str_contains($integrationPage, $integration['payment_secret']) && !str_contains($integrationPage, $integration['sms_secret'])
    && str_contains($integrationPage, 'Заменить сохранённый ключ ЮKassa'), 'Write-only secrets survive unrelated changes');

$buyer->request('/basket/add/', 303, ['csrf' => $csrf, 'product' => 6]);
[$basket] = $buyer->request('/korzina/');
check(str_contains($basket, 'value="card"') && str_contains($basket, 'value="sbp"'), 'Configured payment choices');
$promoOrder = ['key' => field($basket, 'key'), 'phone' => '79990000003', 'payment' => 'sbp', 'name' => '', 'promo' => 'new10'] + $form;
$buyer->request('/checkout/', 303, $promoOrder);
$newOrder = row('SELECT * FROM orders WHERE customer_phone = ?', ['+79990000003']);
check($newOrder && $newOrder['discount'] === 389 && $newOrder['total'] === 3891 && $newOrder['house'] === '21/1'
    && $newOrder['customer_name'] === '', 'Promo, full address, payment choice and simplified checkout');
payment_link($newOrder, static function (string $path, array $payload) use ($paymentRef, $confirmation): array {
    check($payload['payment_method_data']['type'] === 'sbp' && $payload['amount']['value'] === '3891.00'
        && $payload['receipt']['items'][0]['amount']['value'] === '3501.00', 'SBP and discounted receipt');
    return ['id' => str_replace('10101010', '20202020', $paymentRef), 'confirmation' => ['confirmation_url' => $confirmation]];
});
$buyer->request('/basket/add/', 303, ['csrf' => $csrf, 'product' => 6]);
[$basket] = $buyer->request('/korzina/');
$buyer->request('/checkout/', 303, ['key' => field($basket, 'key')] + $promoOrder);
[$rejected] = $buyer->request('/korzina/');
check(str_contains($rejected, 'Промокод действует на первый заказ.')
    && (int) query('SELECT COUNT(*) FROM orders WHERE customer_phone = ?', ['+79990000003'])->fetchColumn() === 1, 'Promo cannot be reused');
check(str_contains($rejected, 'name="house" type="text" value="21/1"')
    && str_contains($rejected, 'value="1" data-fee="390" selected')
    && str_contains($rejected, 'value="sbp" selected'), 'Rejected checkout retains delivery fields and selected options');
$buyer->request('/checkout/', 303, ['key' => field($rejected, 'key'), 'phone' => '79990000004', 'payment' => 'card', 'promo' => ''] + $promoOrder);
$cardOrder = row('SELECT * FROM orders WHERE customer_phone = ?', ['+79990000004']);
check($cardOrder && $cardOrder['payment_method'] === 'card', 'Card checkout records the selected method');
check(payment_link($cardOrder, static function (string $path, array $payload) use ($paymentRef, $confirmation): array {
    check($path === 'payments' && $payload['payment_method_data']['type'] === 'bank_card'
        && $payload['amount']['value'] === '4280.00', 'Card request pins method and order total');
    return ['id' => str_replace('10101010', '30303030', $paymentRef), 'confirmation' => ['confirmation_url' => $confirmation]];
}) === $confirmation, 'Card checkout receives payment link');

$recover = new Browser();
[$account, $accountHeaders] = $recover->request('/kabinet/');
check(str_contains($account, 'smart-captcha') && !str_contains($account, 'Заказ №1'), 'Anonymous recovery form');
check(str_contains($accountHeaders, "style-src-elem 'self' 'unsafe-inline'")
    && !str_contains($productHeaders, 'unsafe-inline'), 'Allow SmartCaptcha styles only on the customer account');
$recover->request('/kabinet/sms/', 303, ['csrf' => field($account, 'csrf'), 'consent' => '1', 'phone' => '79990000001']);
check(str_contains($recover->request('/kabinet/')[0], 'пройдите проверку'), 'SMS requires CAPTCHA');
$code = '';
session_name('shashlyk_session');
session_id($recover->sessionId());
session_start();
$providers = [
    'captcha_sitekey' => 'ysc1_test_key', 'captcha_secret' => 'qa-captcha', 'sms_secret' => 'qa-sms',
];
request_customer_code('+79990000001', 'test-captcha-proof', $providers, static function (string $url, array $fields) use (&$code): array {
    if (str_contains($url, 'smartcaptcha.cloud.yandex.ru')) {
        check($fields['token'] === 'test-captcha-proof', 'CAPTCHA checked on server');
        return ['status' => 'ok', 'host' => parse_url(origin(), PHP_URL_HOST)];
    }
    check($url === 'https://smsc.ru/sys/send.php' && $fields['phones'] === '79990000001' && $fields['apikey'] === 'qa-sms', 'SMS sent only to normalized phone');
    preg_match('/[0-9]{6}/', $fields['mes'], $match);
    $code = $match[0];
    return ['id' => 123];
});
try {
    request_customer_code('+79990000001', 'test-captcha-proof', $providers,
        static fn() => throw new RuntimeException('Immediate SMS resend reached a provider'));
    throw new RuntimeException('Immediate SMS resend was accepted');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'через минуту'), 'SMS resend limit shown to user');
}
session_write_close();
[$account] = $recover->request('/kabinet/');
$recoverCsrf = field($account, 'csrf');
$recover->request('/kabinet/vhod/', 303, ['csrf' => $recoverCsrf, 'code' => '000000']);
check(str_contains($recover->request('/kabinet/')[0], 'Неверный код'), 'Wrong OTP rejected');
$recover->request('/kabinet/vhod/', 303, ['csrf' => $recoverCsrf, 'code' => $code]);
[$account] = $recover->request('/kabinet/');
check(str_contains($account, 'Заказ №1') && !str_contains($account, 'Заказ №2') && !str_contains($account, 'data-metrika='), 'SMS grants only matching order history');
$recover->request('/kabinet/vyhod/', 303, ['csrf' => field($account, 'csrf')]);
check(!str_contains($recover->request('/kabinet/')[0], 'Заказ №1'), 'Logout clears access');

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
