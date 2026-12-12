<?php
declare(strict_types=1);

require_once __DIR__ . '/view.php';

function home(): array
{
    $title = 'Доставка шашлыка по Москве';
    $description = 'Шашлык на углях, сеты на компанию и свиные купаты. Выберите маринад и закажите доставку по Москве.';
    $questions = delivery_questions();
    ob_start();
    ?>
<section class="hero">
<img class="hero-photo" src="/assets/hero-grill.webp" alt="" width="1280" height="720" fetchpriority="high">
<video class="hero-video" muted loop playsinline preload="none" data-src="/assets/mangal-hero.webm" aria-hidden="true"></video>
<div class="hero-shade"></div>
<div class="wrapper hero-content">
<p class="eyebrow"><?= svg('pin') ?> Москва и ближнее Подмосковье</p>
<h1>Шашлык<br><em>на углях</em><br>с доставкой</h1>
<p>Любимый маринад, сочное мясо и большие сеты для тех, кого хочется собрать за одним столом.</p>
<div class="hero-actions"><a class="button" href="/menu/">Смотреть меню <?= svg('arrow') ?></a><a class="button outline" href="/dostavka/">Условия доставки</a></div>
</div>
</section>
<section class="promo-strip" aria-label="Скидка на первый заказ"><div class="wrapper">
<div><h2>−10% на первый заказ</h2><p>Введите промокод при оформлении. Скидка действует на блюда.</p></div>
<a href="/menu/" class="promo-code"><span>Промокод</span> <strong><?= PROMO ?></strong> <?= svg('arrow') ?></a>
</div></section>
<section class="wrapper section" id="menu">
<div class="section-header"><h2>Популярное с мангала</h2><a class="section-link" href="/menu/">Всё меню <?= svg('arrow') ?></a></div>
<?php categories(); cards(rows('SELECT * FROM products ORDER BY available DESC, id LIMIT 4')); ?>
</section>
<section class="wrapper section split home-feature">
<div class="product-photo"><?php menu_photo('/assets/set.webp', 'Шашлык, купаты и лаваш на общем блюде', 640, 460, true); ?></div>
<div><h2>Шашлык на компанию</h2><p>Для ужина вдвоём подойдёт сет на 700 г с курицей и свининой. Для большого стола есть двухкилограммовое ассорти с бараниной, купатами и соусами.</p>
<p>Сравните чистый вес мяса и общий вес набора в карточках. При выборе на несколько гостей добавьте картофель, лаваш и соусы по числу порций.</p>
<p class="content-links"><a class="button" href="/menu/sety/">Сравнить сеты</a><a href="/blog/kak-vybrat-set/">Гид по порциям</a></p></div>
</section>
<section class="delivery-strip"><div class="wrapper section">
<div class="section-header"><h2>Какой маринад выбрать</h2><a class="section-link" href="/blog/kakoy-marinad-vybrat/">Сравнить вкусы <?= svg('arrow') ?></a></div>
<div class="home-grid">
<article class="panel"><h3><a href="/menu/na-pripravah/">С паприкой и перцем</a></h3><p>Пряный вкус, от куриного бедра с чесноком до баранины с зирой.</p></article>
<article class="panel"><h3><a href="/menu/na-uksuse/">В уксусном маринаде</a></h3><p>Свинина с репчатым луком и классической кислинкой. К ней подходит картофель.</p></article>
<article class="panel"><h3><a href="/menu/na-limone/">На лимоне</a></h3><p>Цитрусовый аромат, травы и выбор между курицей и свиной шеей.</p></article>
<article class="panel"><h3><a href="/menu/po-domashnemu/">По-домашнему</a></h3><p>Свинина и баранина с луком, кориандром и мягкими специями.</p></article>
</div>
</div></section>
<section class="wrapper section split home-feature">
<div><h2>Готовый шашлык домой или в офис</h2>
<p>В меню можно собрать обед из одной порции мяса и гарнира или заказать готовый шашлык для общего стола. Куриное бедро подойдёт к картофелю и лавашу, а баранину удобно подать с томатным соусом и луком.</p>
<p>Для офиса выбирайте порции по отдельности, если важно раздать блюда быстро. Для семейного стола начните с ассорти и проверьте вес мяса в составе сета.</p>
<p class="content-links"><a href="/menu/">Выбрать готовый шашлык</a><a href="/menu/sety/">Сеты на компанию</a></p></div>
<div><h2>Что добавить к шашлыку</h2>
<p>Лаваш можно подать к сету или завернуть в него мясо вместе с луком. Картофель на углях дополняет пряное блюдо, томатный соус можно разложить по порциям, а ягодный морс взять к общему заказу.</p>
<p>Если в сете уже есть лаваш и соус, загляните в состав перед оформлением. Вес мяса, добавок и общий вес набора указаны отдельно.</p>
<p class="content-links"><a href="/menu/dopolneniya/">Гарниры, лаваш и напитки</a><a href="/menu/kupaty/">Купаты на углях</a></p></div>
</section>
<section class="delivery-strip">
<div class="wrapper section"><div class="section-header"><h2>Доставляем по Москве?</h2><a class="section-link" href="/dostavka/">Проверить зону <?= svg('arrow') ?></a></div>
<p>Выберите зону или уточните адрес у менеджера.</p>
<button type="button" class="button outline" data-geo hidden>Проверить по местоположению</button>
<p role="status" id="geo-result" hidden></p>
<?php delivery_table(); ?>
</div></section>
<section class="wrapper section split home-feature">
<div><h2>Заказ от корзины до курьера</h2><ol class="home-steps">
<li>Выберите блюда по виду мяса, маринаду или весу порции.</li>
<li>Укажите телефон и адрес. Корзина покажет тариф доставки и доступные способы оплаты.</li>
<li>Следите за приготовлением и передачей курьеру в разделе <a href="/kabinet/">«Мои заказы»</a>.</li>
</ol><p>Для быстрого заказа оставьте имя и телефон в карточке. Менеджер подтвердит доставку звонком.</p></div>
<div class="panel"><h3>Шоурум</h3><p><?= e(showroom(settings())) ?></p>
<p>Уточните часы и возможность визита перед поездкой.</p><div class="social"><?= messengers(settings()) ?></div>
<p class="content-links"><a href="tel:<?= TEL ?>"><?= PHONE ?></a><a href="/kontakty/">Контакты</a></p></div>
</section>
<section class="delivery-strip"><div class="wrapper section">
<div class="section-header"><h2>Гид по шашлыку</h2><a class="section-link" href="/blog/">Все статьи <?= svg('arrow') ?></a></div>
<?php article_cards(); ?>
</div></section>
<section class="wrapper section faq"><h2>Частые вопросы</h2>
<?php foreach ($questions as $question => $answer): ?><details><summary><?= e($question) ?></summary><p><?= e($answer) ?></p></details><?php endforeach ?>
</section>
    <?php
    $faq = [];
    foreach ($questions as $question => $answer) {
        $faq[] = ['@type' => 'Question', 'name' => $question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer]];
    }
    return [$title, $description, ob_get_clean(), ['@type' => 'FAQPage', 'mainEntity' => $faq]];
}

function menu_page(string $category): array
{
    [, $title, $description] = CATEGORIES[$category] ?? ['', 'Меню шашлыка с доставкой', 'Сеты, шашлык в четырёх маринадах, купаты и дополнения к блюдам с мангала.'];
    $where = [];
    $params = [];
    if ($category !== '') {
        $where[] = 'category = ?';
        $params[] = $category;
    }
    $meat = param('meat');
    $marinade = param('marinade');
    $sets = param('sets') === '1';
    if (isset(MEATS[$meat])) {
        $where[] = 'meat = ?';
        $params[] = $meat;
    }
    if (isset(MARINADES[$marinade])) {
        $where[] = 'marinade = ?';
        $params[] = $marinade;
    }
    if ($sets) {
        $where[] = "category = 'sety'";
    }
    $products = rows('SELECT * FROM products' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY available DESC, id', $params);
    ob_start();
    $parents = $category !== '' ? ['/menu/' => 'Меню'] : [];
    heading($title, $description, $parents);
    ?>
<section class="wrapper content">
<?php categories($category); ?>
<form method="get" class="filter panel">
<label>Мясо<select name="meat"><?= options(['' => 'Любое'] + MEATS, $meat) ?></select></label>
<label>Маринад<select name="marinade"><?= options(['' => 'Любой'] + MARINADES, $marinade) ?></select></label>
<label class="checkbox"><input type="checkbox" name="sets" value="1" <?= $sets ? 'checked' : '' ?>>Только сеты</label>
<button class="button outline">Найти блюда</button>
<?php if ($meat || $marinade || $sets): ?><a href="<?= $category ? '/menu/' . e($category) . '/' : '/menu/' ?>">Сбросить</a><?php endif ?>
</form>
<?php if ($products): cards($products); else: ?><p class="panel">Подходящих блюд нет. Выберите другие фильтры.</p><?php endif ?>
<p class="content-links"><a href="/dostavka/">Доставка и оплата</a><a href="/blog/kak-vybrat-set/">Как выбрать сет</a></p>
</section>
    <?php
    return [$title, $description, ob_get_clean(), [], $meat || $marinade || $sets, $parents];
}

function product_page(array $product): array
{
    $name = $product['name'];
    $title = $name . ' с доставкой по Москве';
    $summary = preg_split('/(?<=[.!?])\s+/u', trim($product['description']), 2, PREG_SPLIT_NO_EMPTY)[0] ?? '';
    $serving = $product['weight'] . ', ' . money($product['price']);
    $description = "$name — $serving. " . ($summary !== '' ? rtrim($summary, '.!?') . '. ' : '') . 'Доставка по Москве.';
    $image = product_image($product);
    $category = '/menu/' . $product['category'] . '/';
    $parents = ['/menu/' => 'Меню', $category => CATEGORIES[$product['category']][1]];
    $profile = dish_details($product);
    ob_start();
    heading($name, $serving . '. Доставка по Москве.', $parents);
    ?>
<section class="wrapper content split">
<div class="product-photo"><?php if ($image): menu_photo($image, $name, 640, 460); else: ?><?= svg('flame') ?><?php endif ?></div>
<div class="panel product-details">
<p class="eyebrow"><?= e(CATEGORIES[$product['category']][0]) ?> · <?= e($product['weight']) ?></p>
<p class="price"><?= money($product['price']) ?></p>
<p><?= e($product['description']) ?></p>
<?php if ($product['available']): ?>
<form method="post" action="/basket/add/"><?= csrf_field() ?><input type="hidden" name="product" value="<?= $product['id'] ?>"><button class="button" type="submit"><?= svg('bag') ?> В корзину</button></form>
<?php if (orders_enabled()): ?><details class="quick"><summary>Быстрый заказ</summary>
<form method="post" action="/checkout/" class="form">
<input type="hidden" name="mode" value="quick"><input type="hidden" name="payment" value="cash"><input type="hidden" name="key" value="<?= e(order_key()) ?>"><input type="hidden" name="product" value="<?= $product['id'] ?>">
<p>Достаточно имени и телефона. Менеджер подтвердит адрес, минимальную сумму и доставку.</p>
<?= label('name', 'Имя') ?><?= label('phone', 'Телефон', 'tel', customer_phone()) ?>
<?= label('promo', 'Промокод', 'text', '', false) ?><?= order_fields() ?>
<button type="submit" class="button">Жду звонка</button>
</form>
</details><?php endif ?>
<?php else: ?><p class="notice">Блюдо временно в стоп-листе.</p><?php endif ?>
<p class="content-links"><a href="<?= e($category) ?>">Все блюда категории</a><a href="/dostavka/">Условия доставки</a></p>
</div></section>
<?php if ($profile['detail'] || $profile['composition'] || $profile['energy'] !== null): ?>
<section class="wrapper content dish-profile">
<?php if ($profile['detail']): ?><h2>О блюде</h2><?php foreach (preg_split('/\R\h*\R/', $profile['detail']) as $paragraph): ?><p><?= e($paragraph) ?></p><?php endforeach ?><?php endif ?>
<?php if ($profile['composition']): ?><h2>Состав<?= $product['category'] === 'sety' ? ' и вес порций' : '' ?></h2><p><?= e($profile['composition']) ?></p><?php endif ?>
<?php if ($profile['energy'] !== null): ?>
<h2>Пищевая ценность на <?= str_contains($product['weight'], 'мл') ? '100 мл' : '100 г' ?></h2>
<dl class="nutrition"><?php foreach (['energy' => 'Энергия, ккал', 'protein' => 'Белки, г', 'fat' => 'Жиры, г', 'carbs' => 'Углеводы, г'] as $key => $label): ?>
<div><dt><?= e($label) ?></dt><dd><?= e(str_replace('.', ',', (string) $profile[$key])) ?></dd></div>
<?php endforeach ?></dl>
<p>Значения ориентировочные и зависят от партии. Если у вас есть аллергия, уточните ингредиенты <a href="/kontakty/">перед заказом</a>.</p>
<?php endif ?>
</section>
<?php endif ?>
<?php if ($related = rows('SELECT * FROM products WHERE category = ? AND id != ? AND available = 1 ORDER BY id LIMIT 4', [$product['category'], $product['id']])): ?>
<section class="wrapper section related-dishes"><div class="section-header"><h2>Другие блюда категории</h2>
<a class="section-link" href="<?= e($category) ?>">Смотреть все <?= svg('arrow') ?></a></div>
<?php cards($related); ?></section>
<?php endif ?>
    <?php
    $schema = ['@type' => 'Product', 'name' => $name, 'description' => $product['description'], 'sku' => $product['slug'],
        'category' => CATEGORIES[$product['category']][0], 'url' => origin(product_url($product)),
        'offers' => ['@type' => 'Offer', 'url' => origin(product_url($product)), 'priceCurrency' => 'RUB',
            'price' => $product['price'], 'availability' => orders_enabled() && $product['available']
                ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock']];
    if ($image) {
        $schema['image'] = origin($image);
    }
    return [$title, $description, ob_get_clean(), $schema, false, $parents];
}

function static_page(string $path): array
{
    [$title, $description] = PAGES[$path];
    $settings = settings();
    ob_start();
    if ($path === '/kontakty/') {
        echo '<div class="contact-page">';
    }
    heading($title, $description);
    echo '<section class="wrapper content' . ($path === '/kontakty/' ? '' : ' prose') . '">';
    switch ($path) {
        case '/dostavka/': ?>
<h2>Зоны доставки</h2><?php delivery_table(); ?>
<h2>Подтверждение и оплата</h2><p><?= e(delivery_questions()['Как оплатить заказ?']) ?> Для быстрого заказа оставьте имя и телефон. Для заказа через корзину мы покажем стоимость доставки до оформления.</p>
<p>Если адрес находится рядом с границей зоны, <a href="tel:<?= TEL ?>">уточните его по телефону</a>.</p>
<p><a class="button" href="/menu/">Выбрать блюда</a></p>
        <?php break; case '/o-kompanii/': ?>
<h2>Мясо на углях и четыре маринада</h2><p>«Шашлык доставка» — меню блюд с мангала, купатов и сетов по Москве. В карточках указан состав блюда, вес порции и цена. В ассортименте есть пряный, уксусный, лимонный и домашний маринады.</p>
<p>Подбираете сет на компанию? <a href="/blog/kak-vybrat-set/">Посмотрите гид по порциям</a>. Ингредиенты, аллергены и условия заказа можно <a href="/kontakty/">уточнить у менеджера</a>.</p>
<p>Иллюстрации и анимация на главной показывают пример приготовления и подачи.</p>
        <?php break; case '/kontakty/': ?>
<div class="split contact-grid">
<section class="panel contact-card">
<h2><?= svg('phone') ?> Связь по заказам</h2>
<p><a class="contact-number" href="tel:<?= TEL ?>"><?= PHONE ?></a></p>
<p>Уточните состав блюда, условия доставки или статус заказа.</p>
<div class="social"><?= messengers($settings) ?></div>
</section>
<section class="panel contact-card">
<h2><?= svg('pin') ?> Шоурум</h2>
<address><?= e(showroom($settings)) ?></address>
<p><?= e(($settings['hours'] ?? '') ?: 'Время визита и доставки уточняйте у менеджера.') ?></p>
<p><a href="/dostavka/">Зоны и цены доставки</a></p>
</section>
</div>
<?php if (orders_enabled()): ?>
<div class="split contact-grid contact-forms">
<section class="panel contact-card"><h2>Заказать звонок</h2><?php inquiry_form('callback', false); ?></section>
<section class="panel contact-card"><h2>Задать вопрос</h2><?php inquiry_form('message', false); ?></section>
</div>
<?php endif ?>
        <?php break; case '/otzyvy/': ?>
<p><?= review_widget($settings) ?></p>
<?php foreach (rows('SELECT name, comment, created FROM inquiries WHERE type = ? AND approved = 1 ORDER BY id DESC LIMIT 50', ['review']) as $review): ?>
<blockquote class="panel"><p><?= e($review['comment']) ?></p><footer><?= e($review['name']) ?> · <?= e(local_date($review['created'])) ?></footer></blockquote>
<?php endforeach ?>
<h2>Оставить отзыв</h2><?php if (orders_enabled()) { inquiry_form('review'); } else { echo '<p>Отзывы появятся после запуска.</p>'; } ?>
        <?php break; case '/blog/': ?>
<?php article_cards(); ?>
        <?php break; case '/privacy/': ?>
<h2>Данные заказа и обращений</h2><p>Для подтверждения и исполнения заказа обрабатываются имя, телефон, адрес доставки, состав заказа и комментарий. Обращения и отзывы обрабатываются для ответа или публикации после модерации. Имя и отзыв могут публиковаться с вашего согласия.</p>
<h2>Хранение и сервисы</h2><p>Сессия сайта хранит корзину и защищает отправку форм. С вашего согласия сайт подключает указанную в баннере аналитику. Карточные данные передаются на стороне платёжного сервиса. Вопросы, доступ и исправление данных — по <a href="tel:<?= TEL ?>">телефону</a>.</p>
<p>Для входа в кабинет используется проверка SmartCaptcha. При запросе кода номер телефона передаётся SMSC для доставки СМС. В кабинете показываются заказы из текущей сессии, а после проверки номера — история по этому номеру.</p>
<p><?= e(seller_details($settings)) ?></p>
        <?php break; case '/oferta/': ?>
<h2>Оформление и доставка</h2><p>Вы выбираете блюда, указываете контакт и адрес. Менеджер подтверждает состав, итоговую сумму и время. В заказе через корзину стоимость доставки рассчитывается по выбранной зоне.</p>
<h2>Оплата и претензии</h2><p>Доступные способы оплаты показаны при оформлении. Для отмены, возврата или обращения по качеству сообщите номер заказа по <a href="tel:<?= TEL ?>">телефону</a>. Продавец рассматривает обращение по применимым правилам защиты потребителей.</p>
<p>Промокод <?= PROMO ?> даёт скидку 10% на блюда в первом заказе по номеру телефона. Доставка оплачивается отдельно. Минимальную сумму считаем до скидки, скидку округляем до целого рубля.</p>
<p><?= e(seller_details($settings)) ?></p>
        <?php break; case '/terms/': ?>
<h2>Пользование сайтом</h2><p>Указывайте актуальный телефон и сведения о доставке. Не публикуйте чужие персональные данные и материалы без разрешения. Отзывы с раскрытием личных сведений, спамом и оскорблениями отклоняются.</p>
<p>Сведения об обработке данных доступны в <a href="/privacy/">политике конфиденциальности</a>, условия заказа — в <a href="/oferta/">оферте</a>.</p>
        <?php break;
    }
    echo '</section>';
    if ($path === '/kontakty/') {
        echo '</div>';
    }
    return [$title, $description, ob_get_clean()];
}

function article_cards(): void
{
    echo '<div class="zone-grid">';
    foreach (ARTICLES as $slug => [$name, $summary, , $sections]) {
        ?>
<article class="panel"><h3><a href="/blog/<?= e($slug) ?>/"><?= e($name) ?></a></h3>
<p><?= e($summary) ?></p><p><?= article_reading_minutes($sections) ?> мин чтения</p></article>
        <?php
    }
    echo '</div>';
}

function article_page(string $slug): array
{
    [$title, $description, $link, $sections] = ARTICLES[$slug];
    ob_start();
    $parents = ['/blog/' => 'Блог'];
    heading($title, $description, $parents);
    echo '<article class="wrapper content prose"><p>' . article_reading_minutes($sections) . ' мин чтения</p>';
    $images = [];
    foreach ($sections as [$heading, $image, $caption, $text]) {
        $path = '/assets/' . $image . '.webp';
        $images[] = origin($path);
        ?>
<h2><?= e($heading) ?></h2>
<figure class="article-figure"><?php menu_photo($path, $caption, 640, 460, true); ?><figcaption><?= e($caption) ?></figcaption></figure>
<?php foreach (preg_split('/\R\h*\R/', $text) as $paragraph): ?><p><?= e($paragraph) ?></p><?php endforeach ?>
        <?php
    }
    echo '<p><a class="button" href="' . e($link) . '">Смотреть блюда</a></p></article>';
    return [$title, $description, ob_get_clean(), [
        '@type' => 'Article', 'headline' => $title, 'description' => $description, 'image' => $images[0],
        'author' => ['@type' => 'Organization', '@id' => origin('/#restaurant'), 'name' => BRAND],
    ], false, $parents];
}

function cart_page(): array
{
    $basket = basket();
    $draft = $_SESSION['checkout_draft'] ?? [];
    unset($_SESSION['checkout_draft']);
    $title = 'Корзина';
    $description = 'Проверьте блюда и выберите способ доставки.';
    ob_start();
    heading($title, $description);
    ?>
<section class="wrapper content">
<?php if (!$basket): ?><div class="panel"><p>Корзина пуста.</p><a class="button" href="/menu/">Выбрать блюда</a></div>
<?php else: ?>
<div class="split"><div class="panel">
<form method="post" action="/basket/update/" class="form"><?= csrf_field() ?>
<?php foreach ($basket as $item): ?>
<div class="cart-row"><label><a href="<?= e(product_url($item)) ?>"><?= e($item['name']) ?></a><input type="number" min="0" max="20" value="<?= $item['quantity'] ?>" name="qty[<?= $item['id'] ?>]" aria-label="Количество: <?= e($item['name']) ?>"></label><span><?= money($item['price'] * $item['quantity']) ?><?= $item['available'] ? '' : ' · стоп-лист' ?></span></div>
<?php endforeach ?>
<p class="price"><?= money(basket_total($basket)) ?></p>
<p>Укажите 0, чтобы удалить блюдо.</p><button class="button outline">Обновить корзину</button>
</form>
</div><div class="panel"><h2>Доставка</h2>
<?php if (orders_enabled()): ?>
<form action="/checkout/" method="post" class="form" data-checkout data-subtotal="<?= basket_total($basket) ?>">
<input type="hidden" name="key" value="<?= e(order_key()) ?>">
<?= label('phone', 'Телефон', 'tel', $draft['phone'] ?? customer_phone()) ?>
<label>Зона<select name="zone" required><option value="">Выберите зону</option>
<?php foreach (zones() as $zone): ?><option value="<?= $zone['id'] ?>" data-fee="<?= $zone['fee'] ?>"<?= ($draft['zone'] ?? 0) === $zone['id'] ? ' selected' : '' ?>><?= e($zone['name']) ?> · <?= money($zone['fee']) ?> · минимум <?= money($zone['minimum']) ?></option><?php endforeach ?>
</select></label>
<div class="address-fields"><?= delivery_address_fields($draft, true) ?></div>
<label>Комментарий <textarea name="comment" rows="2" maxlength="400"><?= e($draft['comment'] ?? '') ?></textarea></label>
<label>Оплата <select name="payment"><?= options(payment_methods(), $draft['payment'] ?? '') ?></select></label>
<?= label('promo', 'Промокод', 'text', $draft['promo'] ?? '', false) ?>
<span class="form-note" data-promo-preview data-promo="<?= PROMO ?>" data-percent="<?= PROMO_PERCENT ?>" hidden>Предварительная цена с промокодом на первый заказ</span>
<output class="price" data-checkout-total><?= money(basket_total($basket)) ?></output>
<?= order_fields() ?><button type="submit" class="button">Оформить заказ <?= svg('arrow') ?></button></form>
<?php else: ?><p>Онлайн-заказ откроется после запуска. Для заказа позвоните нам.</p><a class="button" href="tel:<?= TEL ?>"><?= PHONE ?></a><?php endif ?>
</div></div>
<?php endif ?></section>
    <?php
    return [$title, $description, ob_get_clean(), [], true];
}

function tracking_page(array $order, bool $receipt = false): array
{
    $title = 'Заказ №' . $order['id'];
    $description = 'Текущий статус и оплата заказа.';
    ob_start();
    heading($title, $description);
    ?>
<section class="wrapper content"><div class="panel tracking">
<h2><?= e(CUSTOMER_STATUS[$order['status']] ?? STATUS[$order['status']]) ?></h2>
<?php if ($order['status'] !== 'cancelled'): ?>
<?php $current = array_search($order['status'], array_keys(CUSTOMER_STATUS), true); ?>
<ol class="order-progress" aria-label="Этапы заказа">
<?php foreach (array_values(CUSTOMER_STATUS) as $step => $label): ?>
<li<?= $step === $current ? ' aria-current="step"' : '' ?><?= $step < $current ? ' class="done"' : '' ?>><?= e($label) ?></li>
<?php endforeach ?></ol>
<?php endif ?>
<p><?= e(payment_label($order)) ?> · <?= money($order['total']) ?><?= $order['source'] === 'quick' && $order['zone_name'] === '' ? ' без доставки до подтверждения' : '' ?></p>
<?php if ($order['discount']): ?><p>Скидка <?= PROMO ?> · <?= money($order['discount']) ?></p><?php endif ?>
<?php if (!$receipt && $order['payment_method'] !== 'cash' && $order['status'] !== 'cancelled' && $order['payment_status'] === 'pending'): ?>
<form action="/pay/" method="post"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($order['token']) ?>"><button class="button">Перейти к оплате</button></form>
<?php endif ?>
<?php if ($receipt): ?>
<form action="/zakaz/ssylka/" method="post"><?= csrf_field() ?><input type="hidden" name="order" value="<?= $order['id'] ?>"><button class="button outline">Получить ссылку для отслеживания</button></form>
<?php endif ?>
<p class="content-links"><a href="/kabinet/">Мои заказы</a><a href="">Обновить статус</a><a href="tel:<?= TEL ?>"><?= PHONE ?></a></p>
</div></section>
    <?php
    return [$title, $description, ob_get_clean(), [], true];
}

function customer_page(): array
{
    $number = customer_phone();
    $settings = settings();
    $orders = customer_orders($number, max(0, (int) param('before')));
    $challenge = $_SESSION['sms_challenge'] ?? null;
    $title = 'Мои заказы';
    $description = 'Статус доставки и история заказов.';
    ob_start();
    heading($title, $description);
    ?>
<section class="wrapper content account">
<div class="panel">
<h2><?= $number !== '' ? 'История заказов' : 'Заказы с этого устройства' ?></h2>
<?php if (!$orders): ?><p>Здесь появятся оформленные заказы.</p><a class="button" href="/menu/">Открыть меню</a><?php endif ?>
<ul class="account-orders"><?php foreach (array_slice($orders, 0, 20) as $order): ?>
<li><a href="/zakaz/<?= e($order['token']) ?>/">Заказ №<?= $order['id'] ?></a>
<span><?= e(CUSTOMER_STATUS[$order['status']] ?? STATUS[$order['status']]) ?> · <?= money($order['total']) ?></span>
<time><?= e(local_date($order['created'])) ?></time></li>
<?php endforeach ?></ul>
<?php if (count($orders) > 20): ?><a href="?before=<?= $orders[19]['id'] ?>">Предыдущие заказы</a><?php endif ?>
</div>
<?php if ($number !== ''): ?>
<form action="/kabinet/vyhod/" method="post" class="form panel">
<p>Вход выполнен по номеру <?= e($number) ?>.</p><?= csrf_field() ?><button class="button outline">Выйти</button>
</form>
<?php elseif (sms_login_enabled($settings)): ?>
<?php if ($challenge && $challenge['expires'] > time()): ?>
<form action="/kabinet/vhod/" method="post" class="form panel"><?= csrf_field() ?>
<h2>Введите код из СМС</h2><label>Код<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
<button class="button">Войти</button></form>
<?php endif ?>
<form action="/kabinet/sms/" method="post" class="form panel"><?= csrf_field() ?>
<h2><?= $challenge ? 'Запросить новый код' : 'Войти по телефону' ?></h2>
<p>Подтвердите номер, чтобы увидеть всю историю заказов.</p>
<?= label('phone', 'Телефон', 'tel', $challenge['number'] ?? '') ?>
<label class="checkbox"><input type="checkbox" name="consent" value="1" required>Согласен на обработку номера по <a href="/privacy/">политике конфиденциальности</a></label>
<div class="smart-captcha" data-sitekey="<?= e($settings['captcha_sitekey']) ?>"></div>
<noscript><p>Для проверки в форме входа включите JavaScript.</p></noscript>
<button class="button outline">Получить СМС</button></form>
<?php else: ?>
<div class="panel"><p>Для заказа с другого устройства используйте сохранённую ссылку или уточните статус по телефону.</p><a href="tel:<?= TEL ?>"><?= PHONE ?></a></div>
<?php endif ?>
</section>
    <?php
    return [$title, $description, ob_get_clean(), [], true];
}
