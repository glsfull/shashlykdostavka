# Шашлык доставка

Русскоязычная витрина доставки шашлыка по Москве с заказом через корзину и CRM. [Предпросмотр на домене](https://shashlykdostavka.ru/).

## Локальный запуск

Требуются PHP 8.2+, `pdo_sqlite`, `mbstring`, `curl` и SQLite 3.35+. Для прогона также нужен `simplexml`.

```bash
SHASHLYK_ORIGIN=http://127.0.0.1:8080 SHASHLYK_ORDERS_ENABLED=1 \
  php -S 127.0.0.1:8080 -t public public/router.php
./experiments/check.sh
```

База создаётся в `var/` при первом запросе. Чтобы войти в `/admin/`, создайте пользователя по [инструкции администратора](docs/admin.md).

## Документы

- [Дорожная карта и приёмка](docs/roadmap.md)
- [Семантическое ядро](docs/semantics.md), [данные Wordstat](docs/wordstat.csv), [конкуренты и цены](docs/market.md)
- [SEO-чек-лист](docs/seo.md), [архитектура](docs/architecture.md), [карта URL](docs/url-map.csv)
- [Дизайн-система](docs/design.md) и [спецификация CRM](docs/crm.md)
- [Редакционный план на 500 статей](docs/blog.md)
- [Инструкция администратора и развёртывание](docs/admin.md)
- [Отчёт о запуске](docs/launch.md)
