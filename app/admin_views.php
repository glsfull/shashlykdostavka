<?php
declare(strict_types=1);

function admin_shell(string $title, ?array $user, callable $render, string $section = ''): void
{
    $message = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    ?>
<!doctype html>
<html lang="ru" data-bs-theme="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | CRM · <?= BRAND ?></title><link rel="icon" href="/assets/flame.svg" type="image/svg+xml">
<?php if ($user): ?><link rel="stylesheet" href="/assets/vendor/tabler-1.8.2.min.css"><?php endif ?>
<link rel="stylesheet" href="/assets/store.css?v=4"><link rel="stylesheet" href="/assets/crm.css"><?php if ($section === '' && $user): ?><script src="/assets/crm.js?v=2" defer></script><?php endif ?></head>
<body class="crm">
<a class="skip" href="#main">К содержанию</a>
<header class="crm-header"><div class="wrapper"><?= brand() ?>
<?php if ($user): ?><span><?= e($user['username']) ?> · <?= $user['role'] === 'admin' ? 'Администратор' : 'Менеджер' ?></span>
<form action="/admin/logout/" method="post"><?= csrf_field() ?><button class="button outline">Выйти</button></form><?php endif ?>
</div></header>
<?php if ($user): ?><nav class="wrapper categories" aria-label="Разделы CRM">
<?php foreach (ADMIN_SECTIONS as $link => $text): ?>
<?php if ($user['role'] === 'admin' || !in_array($link, ADMIN_ONLY, true)): ?><a href="/admin/<?= e($link) ?>"<?= $section === $link ? ' aria-current="page"' : '' ?>><?= e($text) ?></a><?php endif ?>
<?php endforeach ?></nav><?php endif ?>
<main class="wrapper crm-main" id="main">
<h1><?= e($title) ?></h1>
<?php if ($message): ?><p role="status" class="notice"><?= e($message) ?></p><?php endif ?>
<?php $render(); ?>
</main></body></html>
    <?php
}

function admin_dashboard(): void
{
    $labels = [
        'new' => 'Новые', 'active' => 'В работе', 'delivered' => 'Выполнены', 'cancelled' => 'Отменены',
    ];
    $counts = query('SELECT status, COUNT(*) FROM orders GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    $counts['active'] = ($counts['confirmed'] ?? 0) + ($counts['cooking'] ?? 0) + ($counts['courier_wait'] ?? 0) + ($counts['delivery'] ?? 0);
    $local = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
    $utc = new DateTimeZone('UTC');
    $days = ['Сегодня' => $local, 'За 7 дней' => $local->modify('-6 days'), 'За 30 дней' => $local->modify('-29 days')];
    ?>
<div class="row row-cards crm-metrics">
<?php foreach ($labels as $key => $label): ?>
<div class="col-6 col-lg-3"><a class="card card-link h-100" href="/admin/orders/?status=<?= e($key) ?>"><div class="card-body metric"><span><?= e($label) ?></span><strong<?= $key === 'new' ? ' data-new-orders aria-live="polite"' : '' ?>><?= (int) ($counts[$key] ?? 0) ?></strong></div></a></div>
<?php endforeach ?></div>
<h2>Продажи</h2>
<div class="row row-cards crm-metrics">
<?php foreach ($days as $label => $date):
    $since = $date->setTimezone($utc)->format('Y-m-d H:i:s');
    $report = row("SELECT SUM(total) AS revenue, COUNT(*) AS quantity, AVG(total) AS average FROM orders WHERE status = 'delivered' AND payment_status = 'paid' AND fulfilled >= ?", [$since]);
    ?>
<div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body metric"><span><?= e($label) ?></span><strong><?= money((int) $report['revenue']) ?></strong>
<small><?= (int) $report['quantity'] ?> заказов · средний чек <?= money((int) round($report['average'] ?? 0)) ?></small></div></div></div>
<?php endforeach ?>
<?php
$visits = (int) query("SELECT COALESCE(SUM(sessions), 0) FROM visits WHERE day >= date('now', '+3 hours', '-29 days')")->fetchColumn();
$orders = (int) query("SELECT COUNT(*) FROM orders WHERE source IN ('quick', 'basket') AND created >= ?", [$since])->fetchColumn();
?>
<div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body metric"><span>Заказы / сессии главной · 30 дней</span><strong><?= $visits ? e(number_format(100 * $orders / $visits, 1, ',')) . '%' : '—' ?></strong><small><?= $orders ?> заказа · <?= $visits ?> сессий</small></div></div></div>
</div>
<div class="split">
<section class="panel"><h2>Популярные блюда · 30 дней</h2>
<?php
$top = rows("SELECT i.name, SUM(i.quantity) AS quantity FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.status = 'delivered' AND o.fulfilled >= ? GROUP BY i.name ORDER BY quantity DESC LIMIT 10", [$since]);
if (!$top) { echo '<p>Здесь появятся доставленные блюда.</p>'; }
foreach ($top as $item): ?><p><?= e($item['name']) ?> · <?= (int) $item['quantity'] ?> шт.</p><?php endforeach ?>
</section>
<section class="panel"><h2>Недавние заказы</h2>
<?php
$recent = rows('SELECT * FROM orders ORDER BY id DESC LIMIT 5');
if (!$recent) { echo '<p>Новых заказов пока нет.</p>'; }
foreach ($recent as $order): ?><p><a href="/admin/orders/?id=<?= $order['id'] ?>">№ <?= $order['id'] ?> · <?= e(STATUS[$order['status']]) ?></a> · <?= money($order['total']) ?> · <?= e(local_date($order['created'])) ?></p><?php endforeach ?>
</section></div>
    <?php
}

function admin_order_filter(): array
{
    $status = param('status');
    $source = param('source');
    $term = param('q', 100);
    $where = [];
    $params = [];
    if ($status === 'active') {
        $where[] = "status IN ('confirmed', 'cooking', 'courier_wait', 'delivery')";
    } elseif (isset(STATUS[$status])) {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    if (isset(order_sources()[$source])) {
        $where[] = 'source = ?';
        $params[] = $source;
    }
    if ($term !== '') {
        $where[] = '(CAST(id AS TEXT) = ? OR instr(casefold(customer_name), ?) > 0 OR instr(customer_phone, ?) > 0)';
        array_push($params, $term, mb_strtolower($term), preg_replace('/\D/', '', $term) ?: $term);
    }
    $date = param('date');
    if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)) {
        $where[] = "date(created, '+3 hours') = ?";
        $params[] = $date;
    }
    return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
}

function order_sources(): array
{
    return ['basket' => 'Корзина сайта', 'quick' => 'Быстрый заказ', 'repeat' => 'Повтор в CRM'];
}

function pager(string $path, array $params, int $page, bool $hasNext): void
{
    if ($page > 1 || $hasNext) {
        echo '<nav class="content-links" aria-label="Страницы">';
        if ($page > 1) {
            echo '<a href="' . e($path . '?' . http_build_query(['page' => $page - 1] + $params)) . '">Назад</a>';
        }
        if ($hasNext) {
            echo '<a href="' . e($path . '?' . http_build_query(['page' => $page + 1] + $params)) . '">Далее</a>';
        }
        echo '</nav>';
    }
}

function admin_orders(): void
{
    $id = (int) param('id');
    if ($id) {
        admin_order_detail($id);
        return;
    }
    $page = max(1, min(50000, (int) param('page')));
    [$where, $params] = admin_order_filter();
    $orders = rows('SELECT * FROM orders' . $where . ' ORDER BY id DESC LIMIT 51 OFFSET ' . (($page - 1) * 50), $params);
    ?>
<form class="filter panel" method="get">
<?= label('q', 'Номер, имя или телефон', 'search', param('q'), false) ?>
<label>Статус<select name="status"><?= options(['' => 'Все статусы', 'active' => 'В работе'] + STATUS, param('status')) ?></select></label>
<label>Источник<select name="source"><?= options(['' => 'Все источники'] + order_sources(), param('source')) ?></select></label>
<?= label('date', 'Дата', 'date', param('date'), false) ?><button class="button">Найти</button>
<?php if (row('SELECT role FROM users WHERE username = ?', [$_SESSION['admin_user']])['role'] === 'admin'): ?><a href="/admin/export/?<?= e(http_build_query(array_intersect_key($_GET, array_flip(['q', 'status', 'source', 'date'])))) ?>">Экспорт CSV</a><?php endif ?>
</form>
<?php order_table(array_slice($orders, 0, 50)); ?>
<?php pager('/admin/orders/', array_intersect_key($_GET, array_flip(['q', 'status', 'source', 'date'])), $page, count($orders) > 50);
}

function order_table(array $orders): void
{
    if (!$orders) {
        echo '<p class="panel">Заказы не найдены.</p>';
        return;
    }
    ?>
<div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Таблица заказов"><table>
<thead><tr><th>Заказ</th><th>Дата, МСК</th><th>Клиент</th><th>Статус</th><th>Оплата</th><th>Сумма</th><th>Источник</th></tr></thead>
<tbody><?php foreach ($orders as $order): ?><tr>
<td><a href="/admin/orders/?id=<?= $order['id'] ?>">№ <?= $order['id'] ?></a></td><td><?= e(local_date($order['created'])) ?></td><td><?= e($order['customer_name']) ?></td>
<td><span class="status"><?= e(STATUS[$order['status']]) ?></span></td><td><?= e(payment_label($order)) ?></td><td><?= money($order['total']) ?></td><td><?= e(order_sources()[$order['source']]) ?></td>
</tr><?php endforeach ?></tbody></table></div>
    <?php
}

function admin_order_detail(int $id): void
{
    $order = row('SELECT * FROM orders WHERE id = ?', [$id]);
    if (!$order) {
        http_response_code(404);
        echo '<p>Заказ не найден.</p>';
        return;
    }
    $items = rows('SELECT * FROM order_items WHERE order_id = ?', [$id]);
    $choices = array_intersect_key(STATUS, array_flip([$order['status'], ...NEXT_STATUS[$order['status']]]));
    ?>
<p><a href="/admin/orders/">← Список заказов</a></p>
<div class="split">
<section class="panel"><h2>Заказ № <?= $order['id'] ?></h2>
<p><?= e(local_date($order['created'])) ?> · <?= e(order_sources()[$order['source']]) ?></p>
<p><a href="/admin/clients/?phone=<?= rawurlencode($order['customer_phone']) ?>"><?= e($order['customer_name'] ?: 'История клиента') ?></a> · <a href="tel:<?= e($order['customer_phone']) ?>"><?= e($order['customer_phone']) ?></a></p>
<ul><?php foreach ($items as $item): ?><li><?= e($item['name']) ?> × <?= $item['quantity'] ?> — <?= money($item['quantity'] * $item['price']) ?></li><?php endforeach ?></ul>
<?php if ($order['discount']): ?><p>Скидка <?= PROMO ?> · <?= money($order['discount']) ?></p><?php endif ?>
<?php if ($address = order_address($order)): ?><p><?= e($address) ?></p><?php endif ?>
<p>Доставка · <?= e($order['zone_name'] ?: 'Уточнить') ?> · <?= money($order['fee']) ?></p>
<p>Итого <strong><?= money($order['total']) ?></strong> · <?= e(payment_label($order)) ?></p>
<p><a href="/zakaz/<?= e($order['token']) ?>/">Ссылка со статусом для клиента</a></p>
<?php if ($order['payment_method'] !== 'cash' && $order['payment_status'] === 'paid' && $order['status'] === 'cancelled'): ?><p class="notice">Заказ отменён после оплаты. Оформите возврат в кабинете ЮKassa.</p><?php endif ?>
</section>
<form method="post" class="form panel">
<?= csrf_field() ?><input type="hidden" name="id" value="<?= $order['id'] ?>"><input type="hidden" name="old_status" value="<?= e($order['status']) ?>">
<label>Статус<select name="status"><?= options($choices, $order['status']) ?></select></label>
<div class="address-fields"><?= delivery_address_fields($order) ?></div>
<?php if ($order['payment_method'] === 'cash'): ?>
<label>Уточнить зону<select name="zone"><?= options(['' => 'Сохранить текущую зону'] + array_column(zones(), 'name', 'id')) ?></select></label>
<?php if ($order['payment_status'] !== 'paid'): ?><label class="checkbox"><input type="checkbox" name="mark_paid" value="1">Отметить оплату при получении</label><?php endif ?>
<?php endif ?>
<label>Комментарий<textarea name="comment" rows="3" maxlength="400"><?= e($order['comment']) ?></textarea></label>
<button class="button">Сохранить</button>
</form></div>
    <?php
}

function admin_clients(): void
{
    $phone = phone(param('phone'));
    $term = param('q', 100);
    if ($phone) {
        $client = row('SELECT * FROM customers WHERE phone = ?', [$phone]);
        if (!$client) {
            http_response_code(404);
            echo '<p>Клиент не найден.</p>';
            return;
        }
        $orders = rows('SELECT * FROM orders WHERE customer_phone = ? ORDER BY id DESC LIMIT 100', [$phone]);
        echo '<h2>' . e($client['name'] ?: 'История клиента') . '</h2><p><a href="tel:' . e($phone) . '">' . e($phone) . '</a></p>';
        order_table($orders);
        if ($orders) {
            echo '<form method="post" class="content-links">' . csrf_field() . '<label>Повторить заказ<select name="id">' .
                options(array_column(array_map(static fn(array $order): array => $order + ['label' => '№ ' . $order['id'] . ' · ' . local_date($order['created'])], $orders), 'label', 'id')) .
                '</select></label><button class="button">Создать по текущим ценам</button></form>';
        }
        return;
    }
    $page = max(1, min(50000, (int) param('page')));
    $clients = rows("SELECT c.name, c.phone, (SELECT COUNT(*) FROM orders WHERE customer_phone = c.phone) AS quantity FROM customers c WHERE ? = '' OR instr(casefold(c.name), ?) > 0 OR instr(c.phone, ?) > 0 ORDER BY c.created DESC, c.phone LIMIT 51 OFFSET " . (($page - 1) * 50), [
        $term, mb_strtolower($term), preg_replace('/\D/', '', $term) ?: $term,
    ]);
    echo '<form class="filter panel">' . label('q', 'Имя или телефон', 'search', $term, false) . '<button class="button">Найти</button></form>';
    if (!$clients) { echo '<p>Клиенты не найдены.</p>'; }
    foreach (array_slice($clients, 0, 50) as $client): ?>
<p><a href="/admin/clients/?phone=<?= rawurlencode($client['phone']) ?>"><?= e($client['name'] ?: $client['phone']) ?> · <?= e($client['phone']) ?></a> · заказов <?= $client['quantity'] ?></p>
<?php endforeach;
    pager('/admin/clients/', ['q' => $term], $page, count($clients) > 50);
}

function admin_inquiries(): void
{
    $labels = ['callback' => 'Обратный звонок', 'message' => 'Заявка', 'review' => 'Отзыв'];
    $page = max(1, min(50000, (int) param('page')));
    $inquiries = rows('SELECT * FROM inquiries ORDER BY id DESC LIMIT 51 OFFSET ' . (($page - 1) * 50));
    if (!$inquiries) { echo '<p>Обращений пока нет.</p>'; }
    foreach (array_slice($inquiries, 0, 50) as $inquiry): ?>
<article class="panel inquiry"><h2><?= e($labels[$inquiry['type']]) ?> № <?= $inquiry['id'] ?></h2>
<p><?= e($inquiry['name']) ?> · <?= e(local_date($inquiry['created'])) ?><?php if ($inquiry['phone']): ?> · <a href="tel:<?= e($inquiry['phone']) ?>"><?= e($inquiry['phone']) ?></a><?php endif ?></p>
<p><?= e($inquiry['comment']) ?></p>
<?php if ($inquiry['type'] === 'review'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $inquiry['id'] ?>"><input type="hidden" name="approved" value="<?= $inquiry['approved'] ? '0' : '1' ?>"><button class="button outline"><?= $inquiry['approved'] ? 'Снять с публикации' : 'Опубликовать' ?></button></form><?php endif ?>
</article>
    <?php endforeach;
    pager('/admin/inquiries/', [], $page, count($inquiries) > 50);
}

function admin_products(): void
{
    $id = (int) param('id');
    $product = $id ? row('SELECT * FROM products WHERE id = ?', [$id]) : null;
    $profile = $product ? dish_details($product) : [];
    ?>
<div class="split"><div><p><a class="button outline" href="/admin/products/">Добавить блюдо</a></p>
<?php foreach (rows('SELECT * FROM products ORDER BY category, id') as $item): ?>
<p><a href="/admin/products/?id=<?= $item['id'] ?>"><?= e($item['name']) ?></a> · <?= money($item['price']) ?><?= $item['available'] ? '' : ' · стоп-лист' ?></p>
<?php endforeach ?></div>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($product['id'] ?? 0) ?>">
<h2><?= $product ? 'Редактировать блюдо' : 'Добавить блюдо' ?></h2>
<?php if ($product): ?><p><a href="<?= e(product_url($product)) ?>">Карточка на сайте</a></p><?php else: ?><?= label('slug', 'Адрес карточки латиницей') ?><?php endif ?>
<?= label('name', 'Название', 'text', $product['name'] ?? '') ?>
<label>Категория<select name="category"><?= options(category_names(), $product['category'] ?? '') ?></select></label>
<label>Мясо<select name="meat"><?= options(MEATS, $product['meat'] ?? '') ?></select></label>
<label>Маринад<select name="marinade"><?= options(MARINADES, $product['marinade'] ?? '') ?></select></label>
<?= label('weight', 'Вес или объём', 'text', $product['weight'] ?? '') ?>
<?= label('price', 'Цена, ₽', 'number', (string) ($product['price'] ?? '')) ?>
<label>Иллюстрация<select name="image"><?= options(IMAGES, $product['image'] ?? '') ?></select></label>
<label>Краткое описание<textarea name="description" rows="3" maxlength="600" required><?= e($product['description'] ?? '') ?></textarea></label>
<label>Подробное описание и способ приготовления<textarea name="detail" rows="5" maxlength="4000"><?= e($profile['detail'] ?? '') ?></textarea></label>
<label>Состав и вес каждого блюда в сете<textarea name="composition" rows="3" maxlength="2000"><?= e($profile['composition'] ?? '') ?></textarea></label>
<fieldset><legend>Пищевая ценность на 100 г или 100 мл</legend><div class="address-fields">
<?php foreach (['energy' => 'Энергия, ккал', 'protein' => 'Белки, г', 'fat' => 'Жиры, г', 'carbs' => 'Углеводы, г'] as $name => $title): ?>
<?= label($name, $title, 'text', (string) ($profile[$name] ?? ''), false) ?>
<?php endforeach ?></div></fieldset>
<label class="checkbox"><input type="checkbox" name="available" value="1" <?= ($product['available'] ?? 1) ? 'checked' : '' ?>>Есть в наличии</label>
<button class="button">Сохранить</button></form></div>
    <?php
}

function admin_zones(): void
{
    $id = (int) param('id');
    $zone = $id ? row('SELECT * FROM zones WHERE id = ?', [$id]) : null;
    ?>
<div class="split"><div><p><a class="button outline" href="/admin/zones/">Добавить зону</a></p>
<?php foreach (rows('SELECT * FROM zones ORDER BY id') as $item): ?><p><a href="/admin/zones/?id=<?= $item['id'] ?>"><?= e($item['name']) ?></a> · <?= money($item['fee']) ?><?= $item['available'] ? '' : ' · отключена' ?></p><?php endforeach ?></div>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($zone['id'] ?? 0) ?>">
<h2><?= $zone ? 'Редактировать зону' : 'Добавить зону' ?></h2>
<?= label('name', 'Название', 'text', $zone['name'] ?? '') ?>
<?= label('fee', 'Стоимость доставки, ₽', 'number', (string) ($zone['fee'] ?? '')) ?>
<?= label('minimum', 'Минимальный заказ, ₽', 'number', (string) ($zone['minimum'] ?? '')) ?>
<label>Районы и условия<textarea name="note" rows="3" maxlength="400"><?= e($zone['note'] ?? '') ?></textarea></label>
<label class="checkbox"><input type="checkbox" name="available" value="1" <?= ($zone['available'] ?? 1) ? 'checked' : '' ?>>Доступна</label>
<button class="button">Сохранить</button></form></div>
    <?php
}

function admin_settings(): void
{
    $settings = settings();
    $payment = payment_config();
    ?>
<form class="form panel" method="post"><?= csrf_field() ?>
<input type="hidden" name="checkout_settings" value="1">
<h2>Компания</h2>
<?= label('hours', 'Часы работы', 'text', $settings['hours'] ?? '', false) ?>
<?= label('business_address', 'Адрес шоурума', 'text', showroom($settings), false) ?>
<label>Реквизиты продавца и оператора данных<textarea name="legal_name" rows="3" maxlength="600" placeholder="ООО «Ромашка» — демонстрационное наименование"><?= e($settings['legal_name'] ?? '') ?></textarea></label>
<label class="checkbox"><input type="checkbox" name="orders_enabled" value="1" <?= orders_enabled() ? 'checked' : '' ?>>Принимать заказы, заявки и отзывы на сайте</label>
<h2>Telegram и почта</h2>
<?= label('telegram_username', 'Публичный username', 'text', $settings['telegram_username'] ?? '', false) ?>
<?= label('telegram_chat', 'ID чата администратора', 'text', $settings['telegram_chat'] ?? '', false) ?>
<?= label('telegram_bot', empty($settings['telegram_bot']) ? 'Токен бота' : 'Заменить сохранённый токен бота', 'password', '', false) ?>
<label class="checkbox"><input type="checkbox" name="remove_bot" value="1">Удалить токен</label>
<?= label('email', 'Email получателя заказов и заявок', 'email', $settings['email'] ?? config('email')) ?>
<h2>Оплата ЮKassa</h2>
<?= label('payment_shop', 'ID магазина', 'text', $payment['shop'], false) ?>
<?= label('payment_secret', $payment['secret'] === '' ? 'Секретный ключ ЮKassa' : 'Заменить сохранённый ключ ЮKassa', 'password', '', false) ?>
<label class="checkbox"><input type="checkbox" name="remove_payment_secret" value="1">Удалить ключ ЮKassa</label>
<?= label('receipt_vat_code', 'Код НДС для чека (0 — онлайн-оплата недоступна)', 'number', (string) $payment['vat']) ?>
<label class="checkbox"><input type="checkbox" name="payment_card" value="1" <?= ($settings['payment_card'] ?? '1') === '1' ? 'checked' : '' ?>>Принимать оплату картой</label>
<label class="checkbox"><input type="checkbox" name="payment_sbp" value="1" <?= ($settings['payment_sbp'] ?? '0') === '1' ? 'checked' : '' ?>>Принимать оплату через СБП</label>
<h2>Вход клиентов по СМС</h2>
<?= label('sms_secret', empty($settings['sms_secret']) ? 'API-ключ SMSC' : 'Заменить сохранённый ключ SMSC', 'password', '', false) ?>
<label class="checkbox"><input type="checkbox" name="remove_sms_secret" value="1">Удалить ключ SMSC</label>
<?= label('sms_sender', 'Идентификатор отправителя SMSC', 'text', $settings['sms_sender'] ?? '', false) ?>
<?= label('captcha_sitekey', 'Ключ сайта Yandex SmartCaptcha', 'text', $settings['captcha_sitekey'] ?? '', false) ?>
<?= label('captcha_secret', empty($settings['captcha_secret']) ? 'Секретный ключ SmartCaptcha' : 'Заменить сохранённый ключ SmartCaptcha', 'password', '', false) ?>
<label class="checkbox"><input type="checkbox" name="remove_captcha_secret" value="1">Удалить ключ SmartCaptcha</label>
<h2>Отзывы и аналитика</h2>
<label class="checkbox"><input type="checkbox" name="indexing_enabled" value="1" <?= indexing_enabled() ? 'checked' : '' ?>>Разрешить поисковым роботам индексировать сайт</label>
<?= label('yandex_map', 'Ссылка на организацию в Яндекс Картах', 'url', $settings['yandex_map'] ?? '', false) ?>
<label>Iframe, ссылка или ID бейджа Яндекс Бизнеса<textarea name="yandex_badge" rows="2" maxlength="3000"><?= e($settings['yandex_badge'] ?? '') ?></textarea></label>
<label>Код Яндекс Метрики или ID счётчика<textarea name="metrika" rows="3" maxlength="4000"><?= e($settings['metrika'] ?? '') ?></textarea></label>
<label>Код Google Analytics 4 или ID (G-…)<textarea name="ga" rows="3" maxlength="4000"><?= e($settings['ga'] ?? '') ?></textarea></label>
<button class="button">Сохранить</button></form>
    <?php
}

function admin_users(): void
{
    ?>
<div class="split"><div>
<?php foreach (rows('SELECT username, role FROM users ORDER BY username') as $account): ?>
<form class="account" method="post"><?= csrf_field() ?><input type="hidden" name="username" value="<?= e($account['username']) ?>"><input type="hidden" name="action" value="remove"><span><?= e($account['username']) ?> · <?= $account['role'] === 'admin' ? 'Админ' : 'Менеджер' ?></span><?php if ($account['username'] !== $_SESSION['admin_user']): ?><button class="button outline">Удалить</button><?php endif ?></form>
<?php endforeach ?></div>
<form class="form panel" method="post"><?= csrf_field() ?>
<h2>Добавить сотрудника или заменить пароль</h2>
<?= label('username', 'Почта или имя пользователя') ?><?= label('new_password', 'Новый пароль (не менее 14 символов)', 'password') ?>
<label>Роль<select name="role"><?= options(['manager' => 'Менеджер', 'admin' => 'Администратор']) ?></select></label>
<button class="button">Сохранить</button></form></div>
    <?php
}

function admin_audit(): void
{
    $failed = rows('SELECT * FROM outbox WHERE sent IS NULL AND attempts > 0 ORDER BY id DESC LIMIT 30');
    if ($failed) {
        echo '<h2>Ожидают повторной отправки</h2>';
        foreach ($failed as $event) {
            echo '<p>' . e($event['channel'] . ' · ' . $event['event'] . ' #' . $event['reference'] . ' · попыток ' . $event['attempts']) . '</p>';
        }
    }
    $page = max(1, min(50000, (int) param('page')));
    $audit = rows('SELECT * FROM audit ORDER BY id DESC LIMIT 101 OFFSET ' . (($page - 1) * 100));
    foreach (array_slice($audit, 0, 100) as $event): ?>
<p><?= e(local_date($event['created'])) ?> · <?= e($event['actor']) ?> · <?= e($event['action']) ?> <?= e($event['details']) ?></p>
    <?php endforeach;
    pager('/admin/audit/', [], $page, count($audit) > 100);
}

function admin_export(string $actor): never
{
    [$where, $params] = admin_order_filter();
    audit($actor, 'orders_exported', '');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="orders.csv"');
    $output = fopen('php://output', 'w');
    fwrite($output, "\xef\xbb\xbf");
    fputcsv($output, ['Номер', 'Дата, МСК', 'Клиент', 'Телефон', 'Адрес', 'Зона', 'Статус', 'Оплата', 'Сумма, RUB', 'Источник', 'Комментарий', 'Состав'], ';', '"', '');
    $safe = static fn(string $value): string => preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/', $value) ? "'" . $value : $value;
    $statement = query('SELECT * FROM orders' . $where . ' ORDER BY id DESC', $params);
    while ($order = $statement->fetch()) {
        $items = rows('SELECT name, quantity FROM order_items WHERE order_id = ?', [$order['id']]);
        fputcsv($output, array_map($safe, [
            $order['id'], local_date($order['created']), $order['customer_name'], $order['customer_phone'], order_address($order),
            $order['zone_name'], STATUS[$order['status']], payment_label($order), $order['total'], order_sources()[$order['source']], $order['comment'],
            implode(', ', array_map(static fn(array $item): string => $item['name'] . ' × ' . $item['quantity'], $items)),
        ]), ';', '"', '');
    }
    exit;
}
