<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/pages.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$origin = origin();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');
$imageCdn = menu_cdn() ? ' https://cdn.jsdelivr.net' : '';
$captcha = $path === '/kabinet/' ? ' https://smartcaptcha.cloud.yandex.ru' : '';
// SmartCaptcha inserts style elements when rendering the SMS sign-in widget.
$captchaStyles = $captcha !== '' ? "; style-src-elem 'self' 'unsafe-inline'" : '';
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; img-src 'self' https://mc.yandex.ru https://*.google-analytics.com data:$imageCdn; frame-src https://yandex.ru$captcha; script-src 'self' https://mc.yandex.ru https://www.googletagmanager.com$captcha; connect-src 'self' https://mc.yandex.ru https://*.google-analytics.com https://*.analytics.google.com$captcha$captchaStyles");

try {
    if ($method === 'POST' && $path === '/payment/webhook/') {
        payment_event();
        exit;
    }
    if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
        header('Allow: GET, HEAD, POST');
        http_response_code(405);
        exit;
    }
    if ($method !== 'POST' && $path === '/robots.txt') {
        header('Content-Type: text/plain; charset=UTF-8');
        echo indexing_enabled()
            ? "User-agent: *\nDisallow: /admin/\nDisallow: /crm/\nDisallow: /payment/\nDisallow: /basket/\nDisallow: /inquiry/\nDisallow: /checkout/\nDisallow: /kabinet/\nDisallow: /zakaz/\nSitemap: $origin/sitemap.xml\n"
            : "User-agent: *\nDisallow: /\n";
        exit;
    }
    if ($method !== 'POST' && $path === '/sitemap.xml') {
        header('Content-Type: application/xml; charset=UTF-8');
        $paths = ['/', '/menu/', ...array_keys(PAGES)];
        foreach (array_keys(CATEGORIES) as $slug) {
            $paths[] = '/menu/' . $slug . '/';
        }
        foreach (rows('SELECT slug FROM products ORDER BY id') as $product) {
            $paths[] = product_url($product);
        }
        foreach (array_keys(ARTICLES) as $slug) {
            $paths[] = '/blog/' . $slug . '/';
        }
        echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($paths as $url) {
            echo '<url><loc>' . e(origin($url)) . '</loc></url>';
        }
        echo '</urlset>';
        exit;
    }
    header('Cache-Control: private, no-store');
    $product = null;
    if ($method !== 'POST' && preg_match('~^/blyuda/([a-z0-9-]+)/?$~D', $path, $match)) {
        $product = product_by_url_slug($match[1]);
    }
    $normalized = $product ? product_url($product) : rtrim($path, '/') . '/';
    if ($method !== 'POST' && $normalized !== $path
        && ($product || preg_match('~^/(?:[a-z0-9-]+/)*[a-z0-9-]+$~D', $path))) {
        $search = $_SERVER['QUERY_STRING'] ?? '';
        redirect($normalized . ($search ? '?' . $search : ''), 301);
    }
    start_session();
    if (preg_match('~^/(?:admin|crm)/(.*)$~D', $path, $adminPath)) {
        require dirname(__DIR__) . '/app/admin.php';
        admin_route($adminPath[1], $method);
        exit;
    }
    if ($method === 'POST') {
        check_csrf();
        if (str_starts_with($path, '/kabinet/')) {
            customer_route($path);
        }
        switch ($path) {
            case '/basket/add/':
                $id = (int) input('product');
                if ($id && row('SELECT id FROM products WHERE id = ? AND available = 1', [$id])) {
                    $_SESSION['basket'][$id] = min(20, ($_SESSION['basket'][$id] ?? 0) + 1);
                    $_SESSION['commerce'] = ['event' => 'add_to_cart', 'items' => [['item_id' => (string) $id, 'quantity' => 1]]];
                } else {
                    flash('Блюдо временно в стоп-листе.');
                }
                redirect('/korzina/');
            case '/basket/update/':
                $quantities = $_POST['qty'] ?? [];
                foreach (is_array($quantities) ? $quantities : [] as $id => $quantity) {
                    if (isset($_SESSION['basket'][$id]) && is_string($quantity)) {
                        $count = max(0, min(20, (int) $quantity));
                        if ($count === 0) {
                            unset($_SESSION['basket'][$id]);
                        } else {
                            $_SESSION['basket'][$id] = $count;
                        }
                    }
                }
                redirect('/korzina/');
            case '/checkout/':
                rate_limit('checkout', 20, 600);
                $form = explode('.', input('key'), 2);
                if (count($form) !== 2 || !preg_match('/^[a-f0-9]{48}$/D', $form[0])
                    || !hash_equals(hash_hmac('sha256', $form[0], $_SESSION['csrf']), $form[1])) {
                    http_response_code(400);
                    exit('Обновите страницу заказа.');
                }
                try {
                    $order = submit_order($form[0]);
                    if ($order['source'] === 'basket') {
                        unset($_SESSION['basket'], $_SESSION['checkout_draft']);
                    }
                    $_SESSION['recent_orders'][$order['id']] ??= ['token' => $order['token'], 'conversion' => false];
                    $_SESSION['recent_orders'] = array_slice($_SESSION['recent_orders'], -20, null, true);
                    redirect($order['payment_method'] === 'cash'
                        ? '/zakaz/gotovo/' . $order['id'] . '/' : '/zakaz/' . $order['token'] . '/');
                } catch (DomainException $error) {
                    flash($error->getMessage());
                    $quick = input('mode') === 'quick';
                    if (!$quick && orders_enabled() && input('website') === '') {
                        $_SESSION['checkout_draft'] = checkout_draft();
                    }
                    $product = $quick ? row('SELECT slug FROM products WHERE id = ?', [(int) input('product')]) : null;
                    redirect($product ? product_url($product) : '/korzina/');
                }
            case '/zakaz/ssylka/':
                $recent = $_SESSION['recent_orders'][(int) input('order')] ?? null;
                if ($recent) {
                    redirect('/zakaz/' . $recent['token'] . '/');
                }
                break;
            case '/pay/':
                rate_limit('pay', 15, 600);
                $order = row('SELECT * FROM orders WHERE token = ?', [input('token')]);
                if ($order) {
                    try {
                        $link = payment_link($order);
                        if ($link !== '') {
                            redirect($link);
                        }
                    } catch (Throwable $error) {
                        error_log('Checkout payment #' . $order['id'] . ' ' . get_class($error));
                    }
                    flash('Не удалось начать оплату. Повторите попытку или свяжитесь с менеджером.');
                    redirect('/zakaz/' . $order['token'] . '/');
                }
                break;
            case '/inquiry/':
                rate_limit('inquiry', 8, 600);
                try {
                    submit_inquiry();
                    flash('Спасибо. Сообщение получено.');
                } catch (DomainException $error) {
                    flash($error->getMessage());
                }
                redirect(input('type') === 'review' ? '/otzyvy/' : '/kontakty/');
        }
    }
    $result = null;
    if ($method !== 'POST') {
        if ($path === '/') {
            $result = home();
        } elseif ($path === '/menu/') {
            $result = menu_page('');
        } elseif (preg_match('~^/menu/([a-z0-9-]+)/$~D', $path, $match) && isset(CATEGORIES[$match[1]])) {
            $result = menu_page($match[1]);
        } elseif ($product) {
            $_SESSION['commerce'] ??= ['event' => 'view_item', 'value' => $product['price'], 'items' => [['item_id' => (string) $product['id'], 'item_name' => $product['name'], 'price' => $product['price']]]];
            $result = product_page($product);
        } elseif (isset(PAGES[$path])) {
            $result = static_page($path);
        } elseif (preg_match('~^/blog/([a-z0-9-]+)/$~D', $path, $match) && isset(ARTICLES[$match[1]])) {
            $result = article_page($match[1]);
        } elseif ($path === '/korzina/') {
            $result = cart_page();
        } elseif ($path === '/kabinet/') {
            $result = customer_page();
        } elseif (preg_match('~^/zakaz/gotovo/([1-9][0-9]*)/$~D', $path, $match)
            && ($recent = $_SESSION['recent_orders'][$match[1]] ?? null)
            && ($order = row('SELECT * FROM orders WHERE id = ? AND token = ?', [$match[1], $recent['token']]))) {
            if ($method === 'GET' && !$recent['conversion'] && ($order['payment_method'] === 'cash' || $order['payment_status'] === 'paid')) {
                $_SESSION['recent_orders'][$order['id']]['conversion'] = true;
                $_SESSION['commerce'] = ['event' => 'purchase', 'transaction_id' => (string) $order['id'], 'value' => $order['total'],
                    'items' => rows('SELECT CAST(product_id AS TEXT) AS item_id, name AS item_name, price, quantity FROM order_items WHERE order_id = ?', [$order['id']])];
            }
            $result = tracking_page($order, true);
        } elseif (preg_match('~^/zakaz/([a-f0-9]{48})/$~D', $path, $match) && ($order = row('SELECT * FROM orders WHERE token = ?', [$match[1]]))) {
            $recent = $_SESSION['recent_orders'][$order['id']] ?? null;
            if ($method === 'GET' && $order['payment_method'] !== 'cash' && $order['payment_status'] === 'paid'
                && $recent && !$recent['conversion']) {
                redirect('/zakaz/gotovo/' . $order['id'] . '/');
            }
            $result = tracking_page($order);
        }
    }
    if (!$result) {
        http_response_code(404);
        ob_start();
        heading('Страница не найдена', 'Проверьте адрес или вернитесь к меню.');
        echo '<div class="wrapper content"><a class="button" href="/menu/">Открыть меню</a></div>';
        $result = ['Страница не найдена', 'Откройте каталог шашлыка и сетов.', ob_get_clean(), [], true];
    } elseif ($path === '/' && empty($_SESSION['counted']) && $method === 'GET') {
        query("INSERT INTO visits(day, sessions) VALUES (date('now', '+3 hours'), 1) ON CONFLICT(day) DO UPDATE SET sessions = sessions + 1");
        $_SESSION['counted'] = true;
    }
    web_page($path, ...$result);
} catch (Throwable $error) {
    error_log('Site exception at ' . basename($error->getFile()) . ':' . $error->getLine() . ' (' . get_class($error) . ')');
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code(503);
    header('Retry-After: 30');
    echo 'Сервис временно недоступен. Позвоните нам: ' . PHONE;
}
