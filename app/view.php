<?php
declare(strict_types=1);

require_once __DIR__ . '/customer.php';
require_once __DIR__ . '/articles.php';

const PAGES = [
    '/dostavka/' => ['Доставка и оплата шашлыка в Москве', 'Зоны доставки, минимальный заказ и способы оплаты на сайте «Шашлык доставка».'],
    '/o-kompanii/' => ['О компании', 'Как устроены меню и заказ «Шашлык доставка».'],
    '/otzyvy/' => ['Отзывы о доставке', 'Оставьте отзыв о заказе. Опубликованные отзывы проходят модерацию.'],
    '/kontakty/' => ['Контакты', 'Телефон и мессенджеры «Шашлык доставка» для заказов по Москве.'],
    '/blog/' => ['Гид по шашлыку', 'Как выбрать шашлык, рассчитать порции и подобрать маринад.'],
    '/privacy/' => ['Политика конфиденциальности', 'Как используются контактные данные и сведения о заказе.'],
    '/oferta/' => ['Публичная оферта', 'Условия оформления, подтверждения и доставки заказа.'],
    '/terms/' => ['Пользовательское соглашение', 'Правила работы с каталогом, заказами и отзывами.'],
];

function svg(string $icon): string
{
    $path = match ($icon) {
        'flame' => 'M13 2c1 6-4 6-4 10 0 1 .5 2 1 2-3-1-3-4-3-4-3 3-4 5-4 7a9 9 0 0018 0c0-5-3-9-5-11 0 3-1 4-2 5 1-4 0-7-1-9Z',
        'whatsapp' => 'M20.52 3.48A11.86 11.86 0 0 0 12.06 0C5.46 0 .1 5.36.1 11.95c0 2.11.55 4.17 1.6 5.98L0 24l6.26-1.64a11.98 11.98 0 0 0 5.8 1.48h.01c6.6 0 11.97-5.36 11.97-11.95 0-3.19-1.25-6.2-3.52-8.41zM12.07 21.8h-.01a9.9 9.9 0 0 1-5.03-1.38l-.36-.21-3.71.97.99-3.61-.23-.37a9.85 9.85 0 0 1-1.51-5.25c0-5.46 4.45-9.9 9.86-9.9a9.83 9.83 0 0 1 7 2.9 9.83 9.83 0 0 1 2.9 7c0 5.45-4.45 9.85-9.9 9.85zm5.43-7.4c-.3-.15-1.77-.87-2.05-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.95 1.17-.17.2-.34.22-.64.07-.3-.15-1.27-.47-2.42-1.5-.9-.8-1.5-1.79-1.68-2.09-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.53.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.5-.17-.02-.37-.02-.57-.02-.2 0-.52.08-.8.38-.27.3-1.04 1.02-1.04 2.49s1.07 2.9 1.22 3.1c.15.2 2.1 3.2 5.08 4.49.71.3 1.26.49 1.7.63.72.23 1.37.2 1.88.12.57-.08 1.77-.72 2.02-1.42.25-.7.25-1.3.17-1.43-.07-.12-.27-.2-.57-.34z',
        'telegram' => 'M21.94 3.37 2.66 10.8c-1.32.53-1.31 1.27-.24 1.6l4.8 1.5 11.1-7c.53-.32 1-.15.61.2l-9 8.13-.35 4.91c.51 0 .73-.23 1.02-.51l2.4-2.33 4.99 3.68c.92.51 1.59.25 1.81-.85l3.28-15.44c.34-1.35-.52-1.96-1.14-1.32Z',
        'bag' => 'M5 8h14l2 13H3L5 8Zm3 1V6a4 4 0 1 1 8 0v3',
        'pin' => 'M12 22S5 16 5 10a7 7 0 1 1 14 0c0 6-7 12-7 12Zm0-9a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'arrow' => 'M4 12h15m-6-6 6 6-6 6',
        'menu' => 'M3 6h18M3 12h18M3 18h18',
        'phone' => 'M5 3h4l2 5-3 2c1 3 3 5 6 6l2-3 5 2v4c0 2-2 2-3 2C10 20 4 14 3 6c0-2 1-3 2-3Z',
        default => '',
    };
    $stroke = in_array($icon, ['bag', 'pin', 'arrow', 'menu', 'phone'], true);
    return '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path ' .
        ($stroke ? 'fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"' : 'fill="currentColor"') .
        ' d="' . $path . '"/></svg>';
}

function messengers(array $settings): string
{
    $wa = 'https://wa.me/79969771843?text=' . rawurlencode('Здравствуйте! Хочу заказать шашлык.');
    $tg = $settings['telegram_username'] ?? '';
    return '<a class="icon whatsapp" target="_blank" rel="noopener" href="' . e($wa) . '" aria-label="Написать в WhatsApp">' . svg('whatsapp') . '</a>' .
        '<a class="icon telegram" target="_blank" rel="noopener" href="https://t.me/' . e($tg ?: TEL) . '" aria-label="Написать в Telegram">' . svg('telegram') . '</a>';
}

function brand(): string
{
    return '<a class="brand" href="/" aria-label="Шашлык доставка, главная">' . svg('flame') . '<span>Шашлык<b>доставка</b></span></a>';
}

function web_page(string $path, string $title, string $description, string $main, array $schema = [], bool $noindex = false): void
{
    $settings = settings();
    $canonical = origin($path);
    $active = static fn(string $link): string => str_starts_with($path, $link) ? ' aria-current="page"' : '';
    $index = indexing_enabled() && !$noindex;
    $image = $schema['image'] ?? origin('/assets/hero.webp');
    $message = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    $business = ['@type' => 'Restaurant', '@id' => origin('/#restaurant'), 'name' => BRAND, 'url' => origin('/'),
        'telephone' => TEL, 'servesCuisine' => 'Блюда на углях', 'image' => origin('/assets/hero.webp'),
        'areaServed' => ['Москва', 'Ближнее Подмосковье'], 'hasMenu' => origin('/menu/'), 'priceRange' => '₽₽'];
    $business['address'] = ['@type' => 'PostalAddress', 'streetAddress' => showroom($settings),
        'addressLocality' => 'Москва', 'addressCountry' => 'RU'];
    $graph = [$business];
    if ($schema) {
        $graph[] = $schema;
    }
    if ($path !== '/' && !$noindex) {
        $crumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Главная', 'item' => origin('/')]];
        if (str_starts_with($path, '/blyuda/') || (str_starts_with($path, '/menu/') && $path !== '/menu/')) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => 2, 'name' => 'Меню', 'item' => origin('/menu/')];
        } elseif (str_starts_with($path, '/blog/') && $path !== '/blog/') {
            $crumbs[] = ['@type' => 'ListItem', 'position' => 2, 'name' => 'Блог', 'item' => origin('/blog/')];
        }
        $crumbs[] = ['@type' => 'ListItem', 'position' => count($crumbs) + 1, 'name' => $title, 'item' => $canonical];
        $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $crumbs];
    }
    $receipt = str_starts_with($path, '/zakaz/gotovo/') && http_response_code() !== 404;
    $analyticsExcluded = $noindex && $path !== '/korzina/' && !$receipt;
    $meter = $analyticsExcluded ? '' : trim($settings['metrika'] ?? '');
    $ga = $analyticsExcluded ? '' : trim($settings['ga'] ?? '');
    $commerce = '';
    if (!$analyticsExcluded && isset($_SESSION['commerce'])) {
        if ($meter || $ga) {
            $commerce = json_encode($_SESSION['commerce'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        unset($_SESSION['commerce']);
    }
    ?>
<!doctype html>
<html lang="ru"<?= $meter ? ' data-metrika="' . e($meter) . '"' : '' ?><?= $ga ? ' data-ga="' . e($ga) . '"' : '' ?><?= $commerce ? ' data-commerce="' . e($commerce) . '"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | <?= BRAND ?></title>
<meta name="description" content="<?= e($description) ?>">
<meta name="theme-color" content="#161410">
<?php if (!$index): ?><meta name="robots" content="noindex,follow"><?php endif ?>
<?php if (!$noindex): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif ?>
<meta property="og:type" content="<?= ($schema['@type'] ?? '') === 'Product' ? 'product' : 'website' ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:image" content="<?= e($image) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<link rel="icon" href="/assets/flame.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/store.css?v=3">
<?php if ($path === '/'): ?><link rel="preload" href="/assets/hero.webp" as="image" fetchpriority="high"><?php endif ?>
<script src="/assets/store.js?v=3" defer></script>
<?php if ($path === '/kabinet/' && customer_phone() === '' && sms_login_enabled($settings)): ?>
<script src="https://smartcaptcha.cloud.yandex.ru/captcha.js" defer></script>
<?php endif ?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
</head>
<body>
<a class="skip" href="#main">К содержанию</a>
<header class="site-header">
<div class="header-strip"><div class="wrapper">
<a href="/kontakty/"><?= svg('pin') ?> <span><?= e(showroom($settings)) ?></span></a>
<div><a href="tel:<?= TEL ?>"><?= PHONE ?></a><span class="hours"><i></i><?= e(($settings['hours'] ?? '') ?: 'На связи') ?></span></div>
</div></div>
<div class="wrapper header-inner">
<?= brand() ?>
<button class="nav-toggle icon" type="button" aria-controls="nav" aria-expanded="false" aria-label="Меню"><?= svg('menu') ?></button>
<nav id="nav" aria-label="Основное меню">
<a href="/menu/"<?= $active('/menu/') ?>>Меню</a>
<a href="/dostavka/"<?= $active('/dostavka/') ?>>Доставка</a>
<a href="/blog/"<?= $active('/blog/') ?>>Блог</a>
<a href="/kontakty/"<?= $active('/kontakty/') ?>>Контакты</a>
<a href="/kabinet/"<?= $active('/kabinet/') ?>>Мои заказы</a>
</nav>
<div class="header-social"><?= messengers($settings) ?></div>
<a class="button header-order" href="/korzina/" aria-label="Заказать, открыть корзину"><?= svg('bag') ?><span>Заказать</span><?php if (!empty($_SESSION['basket'])): ?><small><?= (int) array_sum($_SESSION['basket']) ?></small><?php endif ?></a>
</div>
</header>
<main id="main">
<?php if ($message): ?><p role="status" class="notice wrapper"><?= e($message) ?></p><?php endif ?>
<?= $main ?>
</main>
<footer class="site-footer">
<div class="wrapper footer-contact">
<div><strong>Есть вопрос по заказу?</strong><span><?= e(showroom($settings)) ?></span></div>
<a class="footer-phone" href="tel:<?= TEL ?>"><?= PHONE ?></a><div class="social"><?= messengers($settings) ?></div>
</div>
<div class="wrapper footer-grid">
<div><?= brand() ?><p>Шашлык и сеты с доставкой по Москве</p></div>
<div><strong>Меню и доставка</strong><a href="/menu/">Меню</a><a href="/dostavka/">Доставка и оплата</a><a href="/kabinet/">Мои заказы</a><a href="/blog/">Блог</a></div>
<div><strong>О компании</strong><a href="/o-kompanii/">О нас</a><a href="/kontakty/">Контакты</a><?= review_widget($settings) ?><a href="/otzyvy/">Оставить отзыв</a></div>
<div><strong>Документы</strong><a href="/privacy/">Конфиденциальность</a><a href="/oferta/">Оферта</a><a href="/terms/">Пользовательское соглашение</a><?php if ($meter || $ga): ?><button type="button" class="text-button" data-analytics-toggle>Настройки аналитики</button><?php endif ?></div>
</div>
<?php if ($meter || $ga): ?><aside class="analytics-consent" id="analytics-consent" hidden aria-label="Настройки аналитики"><p>Разрешить аналитику посещений? <a href="/privacy/">Конфиденциальность</a></p><button class="button" type="button" data-consent="yes">Разрешить</button> <button class="button outline" type="button" data-consent="no">Отклонить</button></aside><?php endif ?>
</footer>
</body></html>
    <?php
}

function review_widget(array $settings): string
{
    $badge = $settings['yandex_badge'] ?? '';
    $map = ($settings['yandex_map'] ?? '') ?: ($badge ? 'https://yandex.ru/maps/org/' . $badge . '/' : '');
    $demo = 'https://yandex.ru/maps/?text=' . rawurlencode('Шашлык доставка Москва');
    return '<a target="_blank" rel="noopener noreferrer" href="' . e($map ?: $demo) . '">Отзывы на Яндекс Картах' . ($map ? '' : ' · демо') . ' ↗</a>' .
        ($badge ? '<iframe title="Рейтинг в Яндекс Бизнесе" src="https://yandex.ru/sprav/widget/rating-badge/' . e($badge) . '?type=rating" width="150" height="50" loading="lazy" referrerpolicy="no-referrer"></iframe>' : '');
}

function heading(string $title, string $description, string $parent = ''): void
{
    ?>
<section class="wrapper page-intro">
<p class="breadcrumbs"><a href="/">Главная</a> <span>›</span> <?= $parent === 'menu' ? '<a href="/menu/">Меню</a> <span>›</span> ' : ($parent === 'blog' ? '<a href="/blog/">Блог</a> <span>›</span> ' : '') ?><?= e($title) ?></p>
<h1><?= e($title) ?></h1>
<p><?= e($description) ?></p>
</section>
    <?php
}

function categories(string $selected = ''): void
{
    echo '<nav class="categories" aria-label="Категории блюд"><a href="/menu/"' . ($selected === '' ? ' aria-current="page"' : '') . '>Все блюда</a>';
    foreach (category_names() as $slug => $label) {
        echo '<a href="/menu/' . e($slug) . '/"' . ($selected === $slug ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    echo '</nav>';
}

function order_fields(bool $review = false): string
{
    return csrf_field() . '<label class="trap" aria-hidden="true">Сайт<input name="website" tabindex="-1" autocomplete="off"></label>' .
        '<label class="checkbox"><input type="checkbox" name="consent" value="1" required><span>Согласен на ' . ($review ? 'обработку данных и публикацию имени и отзыва' : 'обработку данных для ответа и исполнения заказа') . ' по <a href="/privacy/" target="_blank">политике конфиденциальности</a></span></label>';
}

function order_key(): string
{
    $key = token();
    return $key . '.' . hash_hmac('sha256', $key, $_SESSION['csrf']);
}

function menu_photo(string $path, string $alt, int $width, int $height, bool $lazy = false): void
{
    $cdn = menu_cdn();
    ?>
<img src="<?= e($cdn . $path) ?>" alt="<?= e($alt) ?>" width="<?= $width ?>" height="<?= $height ?>"<?= $lazy ? ' loading="lazy"' : '' ?><?= $cdn ? ' data-local-src="' . e($path) . '"' : '' ?>>
    <?php
}

function cards(array $products): void
{
    echo '<div class="cards">';
    foreach ($products as $product) {
        $url = product_url($product);
        $image = product_image($product);
        ?>
<article class="card">
<a href="<?= e($url) ?>" class="card-image" tabindex="-1" aria-hidden="true">
<?php if ($image): menu_photo($image, '', 480, 340, true); else: ?><?= svg('flame') ?><?php endif ?>
</a>
<div class="card-content"><p class="card-category"><?= e(CATEGORIES[$product['category']][0]) ?> <span>·</span> <?= e($product['weight']) ?></p>
<h3><a href="<?= e($url) ?>"><?= e($product['name']) ?></a></h3>
<p><?= e($product['description']) ?></p>
<div class="card-bottom"><strong><?= money($product['price']) ?></strong>
<?php if ($product['available']): ?>
<form method="post" action="/basket/add/"><?= csrf_field() ?><input type="hidden" name="product" value="<?= $product['id'] ?>"><button class="add" type="submit" aria-label="В корзину: <?= e($product['name']) ?>">+</button></form>
<?php else: ?><span>Стоп-лист</span><?php endif ?>
</div></div></article>
        <?php
    }
    echo '</div>';
}

function zones(): array
{
    return rows('SELECT * FROM zones WHERE available = 1 ORDER BY id');
}

function delivery_questions(): array
{
    return [
        'Куда вы доставляете?' => 'В Москву в пределах МКАД и часть ближнего Подмосковья. Проверьте перечень районов и уточните адрес у менеджера.',
        'Как узнать время доставки?' => 'Менеджер свяжется после оформления и подтвердит актуальное время для вашего адреса.',
        'Как оплатить заказ?' => implode(', ', payment_methods()) . '. Доступные способы указаны в корзине.',
        'Как получить скидку на первый заказ?' => 'Введите ' . PROMO . ' в корзине или в форме быстрого заказа. Скидка 10% действует на блюда, доставка оплачивается отдельно.',
        'Где посмотреть статус заказа?' => 'После оформления откройте «Мои заказы». Чтобы вернуться к истории с другого устройства, войдите по номеру телефона, если подключён вход по СМС.',
    ];
}

function delivery_table(): void
{
    ?>
<div class="zone-grid">
<?php foreach (zones() as $zone): ?>
<article class="panel"><?= svg('pin') ?><h3><?= e($zone['name']) ?></h3>
<p><?= e($zone['note']) ?></p><p><strong><?= money($zone['fee']) ?></strong> за доставку · заказ от <?= money($zone['minimum']) ?></p></article>
<?php endforeach ?>
</div>
    <?php
}

function inquiry_form(string $type): void
{
    ?>
<form class="form panel" action="/inquiry/" method="post">
<input type="hidden" name="type" value="<?= e($type) ?>">
<?= label('name', 'Имя') ?><?= label('phone', 'Телефон', 'tel', '', $type !== 'review') ?>
<?php if ($type !== 'callback'): ?><label><?= $type === 'review' ? 'Отзыв' : 'Сообщение' ?><textarea name="comment" rows="4" maxlength="1500" required></textarea></label><?php endif ?>
<?= order_fields($type === 'review') ?>
<button class="button" type="submit"><?= $type === 'callback' ? 'Жду звонка' : 'Отправить' ?></button>
</form>
    <?php
}
