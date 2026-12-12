<?php
declare(strict_types=1);

const CATEGORIES = [
    'sety' => ['Сеты', 'Сеты шашлыка на компанию', 'Ассорти с мангала для общего стола. Подберите набор по весу и числу гостей.'],
    'na-pripravah' => ['На приправах', 'Шашлык на приправах', 'Мясо с паприкой, перцем и пряными травами. Выберите свинину, курицу или баранину.'],
    'na-uksuse' => ['В уксусе', 'Шашлык в уксусном маринаде', 'Классический маринад с луком и лёгкой кислинкой.'],
    'na-limone' => ['На лимоне', 'Шашлык в лимонном маринаде', 'Лимон и травы для лёгкого цитрусового вкуса.'],
    'po-domashnemu' => ['По-домашнему', 'Шашлык по-домашнему', 'Знакомые сочетания мяса, лука и специй для семейного обеда.'],
    'kupaty' => ['Купаты', 'Купаты гриль', 'Свиные колбаски со специями и румяной корочкой.'],
    'dopolneniya' => ['Дополнения', 'Дополнения к шашлыку', 'Лаваш, соусы, гарниры и напитки к блюдам с мангала.'],
];

const MEATS = ['svinina' => 'Свинина', 'kuritsa' => 'Курица', 'baranina' => 'Баранина', 'assorti' => 'Ассорти', 'bez-myasa' => 'Без мяса'];
const MARINADES = ['spices' => 'Специи', 'vinegar' => 'Уксусный', 'lemon' => 'Лимонный', 'home' => 'Домашний', 'mix' => 'Ассорти', 'none' => 'Без маринада'];

// Keep the stored product identifiers and existing links valid when the public URL changes.
const PRODUCT_URL_SLUGS = [
    'svinina-specii' => 'shashlyk-iz-svinoj-shei',
    'kavkazskiy' => 'shashlyk-po-kavkazski',
    'kuritsa-specii' => 'kurinyj-shashlyk-na-pripravah',
    'baranina-specii' => 'shashlyk-iz-baraniny-na-pripravah',
    'svinina-uksus' => 'shashlyk-iz-svininy-v-uksuse',
    'kuritsa-limon' => 'kurinyj-shashlyk-na-limone',
    'svinina-limon' => 'shashlyk-iz-svininy-na-limone',
    'svinina-domashnyaya' => 'shashlyk-iz-svininy-po-domashnemu',
    'sous' => 'tomatnyj-sous',
    'kartofel' => 'kartofel-na-uglyah',
    'mors' => 'yagodnyj-mors',
];

const INITIAL_PRODUCTS = [
    ['mangal-set', 'Сет «Большой мангал»', 'sety', 'assorti', 'mix', '1 200 г', 2490, 'set', 'Шашлык из свинины и курицы, купаты, маринованный лук, лаваш и соус. Набор на 3–4 гостей.'],
    ['svinina-specii', 'Шашлык из свиной шеи', 'na-pripravah', 'svinina', 'spices', '250 г', 690, 'pork', 'Свинина с паприкой, чёрным перцем и травами. Подаём с маринованным луком.'],
    ['kavkazskiy', 'Шашлык по-кавказски', 'po-domashnemu', 'baranina', 'home', '250 г', 890, 'caucasus', 'Баранина в маринаде из лука, кориандра и чёрного перца.'],
    ['kupaty-svinye', 'Купаты из свинины', 'kupaty', 'svinina', 'spices', '250 г', 590, 'sausage', 'Свиные колбаски с чесноком и специями, поджаренные на углях.'],
    ['set-na-dvoih', 'Сет на двоих', 'sety', 'assorti', 'mix', '700 г', 1490, 'set', 'Свиной и куриный шашлык, лаваш, лук и томатный соус.'],
    ['set-na-kompaniyu', 'Сет на компанию', 'sety', 'assorti', 'mix', '2 000 г', 3890, 'set', 'Три вида шашлыка, купаты, лаваш, лук и соусы. Набор на 5–7 гостей.'],
    ['kuritsa-specii', 'Куриный шашлык на приправах', 'na-pripravah', 'kuritsa', 'spices', '250 г', 490, 'chicken', 'Бедро без кости с паприкой, чесноком и перцем.'],
    ['baranina-specii', 'Шашлык из баранины на приправах', 'na-pripravah', 'baranina', 'spices', '250 г', 890, 'caucasus', 'Баранина с зирой, кориандром и чёрным перцем.'],
    ['svinina-uksus', 'Шашлык из свинины в уксусе', 'na-uksuse', 'svinina', 'vinegar', '250 г', 650, 'pork', 'Свинина в классическом уксусном маринаде с репчатым луком.'],
    ['kuritsa-limon', 'Куриный шашлык на лимоне', 'na-limone', 'kuritsa', 'lemon', '250 г', 520, 'lemon', 'Куриное бедро в маринаде из лимона и ароматных трав.'],
    ['svinina-limon', 'Шашлык из свинины на лимоне', 'na-limone', 'svinina', 'lemon', '250 г', 690, 'lemon', 'Свиная шея, лимонный сок и тимьян.'],
    ['svinina-domashnyaya', 'Шашлык из свинины по-домашнему', 'po-domashnemu', 'svinina', 'home', '250 г', 650, 'caucasus', 'Свинина с луком, кориандром и мягкими специями.'],
    ['lavash', 'Тонкий лаваш', 'dopolneniya', 'bez-myasa', 'none', '80 г', 90, 'lavash', 'Тонкая лепёшка из пшеничной муки. Содержит глютен.'],
    ['sous', 'Томатный соус', 'dopolneniya', 'bez-myasa', 'none', '50 г', 100, 'sauce', 'Томаты, зелень и чеснок.'],
    ['kartofel', 'Картофель на углях', 'dopolneniya', 'bez-myasa', 'none', '200 г', 240, 'potato', 'Картофель с растительным маслом и зеленью.'],
    ['mors', 'Ягодный морс', 'dopolneniya', 'bez-myasa', 'none', '500 мл', 220, 'mors', 'Охлаждённый напиток из ягод.'],
];
