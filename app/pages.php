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
<img class="hero-photo" src="/assets/hero.webp" alt="" width="1440" height="960" fetchpriority="high">
<video class="hero-video" muted loop playsinline preload="none" poster="/assets/hero.webp" data-src="/assets/grill.webm" aria-hidden="true"></video>
<div class="hero-shade"></div>
<div class="wrapper hero-content">
<p class="eyebrow"><?= svg('pin') ?> Москва и ближнее Подмосковье</p>
<h1>Шашлык<br><em>на углях</em><br>с доставкой</h1>
<p>Любимый маринад, сочное мясо и большие сеты для тех, кого хочется собрать за одним столом.</p>
<div class="hero-actions"><a class="button" href="/menu/">Смотреть меню <?= svg('arrow') ?></a><a class="button outline" href="/dostavka/">Условия доставки</a></div>
</div>
<button class="motion-control" type="button" hidden>Остановить анимацию</button>
</section>
<section class="wrapper section" id="menu">
<div class="section-header"><div><p class="eyebrow">Меню с мангала</p><h2>Что закажем?</h2></div><a class="section-link" href="/menu/">Всё меню <?= svg('arrow') ?></a></div>
<?php categories(); cards(rows('SELECT * FROM products ORDER BY available DESC, id LIMIT 4')); ?>
</section>
<section class="delivery-strip">
<div class="wrapper section"><div class="section-header"><div><p class="eyebrow">Куда привезти заказ</p><h2>Доставляем по Москве?</h2></div><a class="section-link" href="/dostavka/">Проверить зону <?= svg('arrow') ?></a></div>
<p>Выберите зону или уточните адрес у менеджера.</p>
<button type="button" class="button outline" data-geo hidden>Проверить по местоположению</button>
<p role="status" id="geo-result" hidden></p>
<?php delivery_table(); ?>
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
    heading($title, $description, $category !== '' ? 'menu' : '');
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
    return [$title, $description, ob_get_clean(), [], $meat || $marinade || $sets];
}

function product_page(array $product): array
{
    $title = $product['name'];
    $description = $product['description'] . ' ' . $product['weight'] . ', ' . money($product['price']) . '.';
    $image = product_image($product);
    $category = '/menu/' . $product['category'] . '/';
    ob_start();
    heading($title, $description, 'menu');
    ?>
<section class="wrapper content split">
<div class="product-photo"><?php if ($image): ?><img src="<?= e($image) ?>" alt="<?= e($title) ?>" width="640" height="460"><?php else: ?><?= svg('flame') ?><?php endif ?></div>
<div class="panel product-details">
<p class="eyebrow"><?= e(CATEGORIES[$product['category']][0]) ?> · <?= e($product['weight']) ?></p>
<p class="price"><?= money($product['price']) ?></p>
<p><?= e($product['description']) ?></p>
<?php if ($product['available']): ?>
<form method="post" action="/basket/add/"><?= csrf_field() ?><input type="hidden" name="product" value="<?= $product['id'] ?>"><button class="button" type="submit"><?= svg('bag') ?> В корзину</button></form>
<?php if (config('orders_enabled')): ?><details class="quick"><summary>Быстрый заказ</summary>
<form method="post" action="/checkout/" class="form">
<input type="hidden" name="mode" value="quick"><input type="hidden" name="payment" value="cash"><input type="hidden" name="key" value="<?= e(order_key()) ?>"><input type="hidden" name="product" value="<?= $product['id'] ?>">
<p>Достаточно имени и телефона. Менеджер подтвердит адрес, минимальную сумму и доставку.</p>
<?= label('name', 'Имя') ?><?= label('phone', 'Телефон', 'tel') ?><?= order_fields() ?>
<button type="submit" class="button">Жду звонка</button>
</form>
</details><?php endif ?>
<?php else: ?><p class="notice">Блюдо временно в стоп-листе.</p><?php endif ?>
<p class="content-links"><a href="<?= e($category) ?>">Все блюда категории</a><a href="/dostavka/">Условия доставки</a></p>
</div></section>
    <?php
    $schema = ['@type' => 'Product', 'name' => $title, 'description' => $product['description'], 'sku' => $product['slug'],
        'category' => CATEGORIES[$product['category']][0], 'url' => origin(product_url($product)),
        'offers' => ['@type' => 'Offer', 'url' => origin(product_url($product)), 'priceCurrency' => 'RUB',
            'price' => $product['price'], 'availability' => config('orders_enabled') && $product['available']
                ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock']];
    if ($image) {
        $schema['image'] = origin($image);
    }
    return [$title, $description, ob_get_clean(), $schema];
}

function static_page(string $path): array
{
    [$title, $description] = PAGES[$path];
    $settings = settings();
    ob_start();
    heading($title, $description);
    echo '<section class="wrapper content prose">';
    switch ($path) {
        case '/dostavka/': ?>
<h2>Зоны доставки</h2><?php delivery_table(); ?>
<h2>Подтверждение и оплата</h2><p><?= e(delivery_questions()['Как оплатить заказ?']) ?> Для быстрого заказа оставьте имя и телефон. Для заказа через корзину мы покажем стоимость доставки до оформления.</p>
<p>Если адрес находится рядом с границей зоны, <a href="tel:<?= TEL ?>">уточните его по телефону</a>.</p>
<p><a class="button" href="/menu/">Выбрать блюда</a></p>
        <?php break; case '/o-kompanii/': ?>
<h2>Мясо на углях и четыре маринада</h2><p>«Шашлык доставка» — меню блюд с мангала, купатов и сетов по Москве. В карточках указан состав блюда, вес порции и цена. В ассортименте есть пряный, уксусный, лимонный и домашний маринады.</p>
<p>Подбираете сет на компанию? <a href="/blog/kak-vybrat-set/">Посмотрите гид по порциям</a>. Ингредиенты, аллергены и условия заказа можно <a href="/kontakty/">уточнить у менеджера</a>.</p>
<p>Иллюстрации показывают пример подачи. Фрагмент видео на главной — <a href="https://commons.wikimedia.org/wiki/File:Yang_rou_chuan.webm">Yang rou chuan</a>, Elissinha, <a href="https://creativecommons.org/licenses/by-sa/4.0/">CC BY-SA 4.0</a>. Фрагмент кадрирован и скорректирован по цвету.</p>
        <?php break; case '/kontakty/': ?>
<div class="split"><div><p class="contact-number"><a href="tel:<?= TEL ?>"><?= PHONE ?></a></p><div class="social"><?= messengers($settings) ?></div>
<p id="telegram"><?= isset($settings['telegram_username']) && $settings['telegram_username'] !== '' ? 'Telegram принимает обращения.' : 'Telegram подключается. Напишите в WhatsApp или позвоните.' ?></p>
<?php if (!empty($settings['business_address'])): ?><p><?= e($settings['business_address']) ?></p><?php endif ?>
<p><?= e($settings['hours'] ?? 'Время доставки подтвердит менеджер.') ?></p><p><a href="/dostavka/">Зоны и цены доставки</a></p></div>
<div><h2>Заказать звонок</h2><?php if (config('orders_enabled')) { inquiry_form('callback'); } ?>
<h2>Задать вопрос</h2><?php if (config('orders_enabled')) { inquiry_form('message'); } else { echo '<p>По вопросам о меню и доставке позвоните нам.</p>'; } ?></div></div>
        <?php break; case '/otzyvy/': ?>
<p><?= review_widget($settings) ?></p>
<?php foreach (rows('SELECT name, comment, created FROM inquiries WHERE type = ? AND approved = 1 ORDER BY id DESC LIMIT 50', ['review']) as $review): ?>
<blockquote class="panel"><p><?= e($review['comment']) ?></p><footer><?= e($review['name']) ?> · <?= e(local_date($review['created'])) ?></footer></blockquote>
<?php endforeach ?>
<h2>Оставить отзыв</h2><?php if (config('orders_enabled')) { inquiry_form('review'); } else { echo '<p>Отзывы появятся после запуска.</p>'; } ?>
        <?php break; case '/blog/': ?>
<div class="zone-grid"><?php foreach (ARTICLES as $slug => [$name, $summary]): ?><article class="panel"><h2><a href="/blog/<?= e($slug) ?>/"><?= e($name) ?></a></h2><p><?= e($summary) ?></p></article><?php endforeach ?></div>
        <?php break; case '/privacy/': ?>
<h2>Данные заказа и обращений</h2><p>Для подтверждения и исполнения заказа обрабатываются имя, телефон, адрес доставки, состав заказа и комментарий. Обращения и отзывы обрабатываются для ответа или публикации после модерации. Имя и отзыв могут публиковаться с вашего согласия.</p>
<h2>Хранение и сервисы</h2><p>Сессия сайта хранит корзину и защищает отправку форм. С вашего согласия сайт подключает указанную в баннере аналитику. Карточные данные передаются на стороне платёжного сервиса. Вопросы, доступ и исправление данных — по <a href="tel:<?= TEL ?>">телефону</a>.</p>
<p><?= e($settings['legal_name'] ?? 'Реквизиты оператора будут опубликованы перед приёмом заказов.') ?></p>
        <?php break; case '/oferta/': ?>
<h2>Оформление и доставка</h2><p>Вы выбираете блюда, указываете контакт и адрес. Менеджер подтверждает состав, итоговую сумму и время. В заказе через корзину стоимость доставки рассчитывается по выбранной зоне.</p>
<h2>Оплата и претензии</h2><p>Доступные способы оплаты показаны при оформлении. Для отмены, возврата или обращения по качеству сообщите номер заказа по <a href="tel:<?= TEL ?>">телефону</a>. Продавец рассматривает обращение по применимым правилам защиты потребителей.</p>
<p><?= e($settings['legal_name'] ?? 'Реквизиты продавца будут опубликованы перед приёмом заказов.') ?></p>
        <?php break; case '/terms/': ?>
<h2>Пользование сайтом</h2><p>Указывайте актуальный телефон и сведения о доставке. Не публикуйте чужие персональные данные и материалы без разрешения. Отзывы с раскрытием личных сведений, спамом и оскорблениями отклоняются.</p>
<p>Сведения об обработке данных доступны в <a href="/privacy/">политике конфиденциальности</a>, условия заказа — в <a href="/oferta/">оферте</a>.</p>
        <?php break;
    }
    echo '</section>';
    return [$title, $description, ob_get_clean()];
}

function article_page(string $slug): array
{
    [$title, $description, $paragraphs, $link] = ARTICLES[$slug];
    ob_start();
    heading($title, $description, 'blog');
    echo '<article class="wrapper content prose">';
    foreach ($paragraphs as $paragraph) {
        echo '<p>' . e($paragraph) . '</p>';
    }
    echo '<p><a class="button" href="' . e($link) . '">Смотреть блюда</a></p></article>';
    return [$title, $description, ob_get_clean(), [
        '@type' => 'Article', 'headline' => $title, 'description' => $description,
        'author' => ['@type' => 'Organization', '@id' => origin('/#restaurant'), 'name' => BRAND],
    ]];
}

function cart_page(): array
{
    $basket = basket();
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
<?php if (config('orders_enabled')): ?>
<form action="/checkout/" method="post" class="form" data-checkout data-subtotal="<?= basket_total($basket) ?>">
<input type="hidden" name="key" value="<?= e(order_key()) ?>">
<?= label('name', 'Имя') ?><?= label('phone', 'Телефон', 'tel') ?>
<label>Зона<select name="zone" required><option value="">Выберите зону</option>
<?php foreach (zones() as $zone): ?><option value="<?= $zone['id'] ?>" data-fee="<?= $zone['fee'] ?>"><?= e($zone['name']) ?> · <?= money($zone['fee']) ?> · минимум <?= money($zone['minimum']) ?></option><?php endforeach ?>
</select></label>
<?= label('address', 'Адрес') ?><label>Комментарий <textarea name="comment" rows="2" maxlength="400"></textarea></label>
<label>Оплата <select name="payment"><?= options(['cash' => 'При получении'] + (payment_enabled() ? ['online' => 'Онлайн через ЮKassa'] : [])) ?></select></label>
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
<h2><?= e(STATUS[$order['status']]) ?></h2>
<p><?= e(payment_label($order)) ?> · <?= money($order['total']) ?><?= $order['source'] === 'quick' ? ' без доставки до подтверждения' : '' ?></p>
<?php if (!$receipt && $order['payment_method'] === 'online' && $order['status'] !== 'cancelled' && $order['payment_status'] === 'pending'): ?>
<form action="/pay/" method="post"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($order['token']) ?>"><button class="button">Перейти к оплате</button></form>
<?php endif ?>
<?php if ($receipt): ?>
<form action="/zakaz/ssylka/" method="post"><?= csrf_field() ?><input type="hidden" name="order" value="<?= $order['id'] ?>"><button class="button outline">Получить ссылку для отслеживания</button></form>
<?php endif ?>
<p><?= $receipt ? 'По ссылке можно проверить статус заказа.' : 'Сохраните ссылку. Обновите страницу, чтобы проверить статус.' ?> Позвонить нам можно по <a href="tel:<?= TEL ?>"><?= PHONE ?></a>.</p>
</div></section>
    <?php
    return [$title, $description, ob_get_clean(), [], true];
}
