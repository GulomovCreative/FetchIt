# Разработка

[English](development.md) | **Русский**

## Окружение

Нужны Node.js 22.22+, 24.15+ или 26+ (версия для CI в `.node-version`), PHP 7.4+ с Composer и Docker.

```sh
npm ci && composer install

npm run build        # src/ → assets/components/fetchit/js/: скрипт в ES2019 и fetchit.d.ts
npm run check:syntax # собранный скрипт разбирается как ES2019
npm run lint         # oxlint
npm run typecheck    # tsc: код и собранные публичные типы глазами сайта (tests/types, после npm run build)
npm test             # Vitest
vendor/bin/phpunit   # PHPUnit
npm run screenshots  # снимки уведомлений в docs/images/, после правок их стилей
npm run logo         # логотип, квадратный знак, картинки для modstore.pro и extras.modx.com и превью ссылок в .github/logo/ (нужна сеть для Google Fonts)
```

## Локальные сайты

Два сайта, MODX 2.8.6 на PHP 7.4 и MODX 3.2.4 на PHP 8.3. Папки компонента из репозитория подключены в оба, поэтому правки PHP и собранного JS видны сразу. Правки в `src/` видны после `npm run build`.

```sh
# если ваши uid/gid не 1000: export HOST_UID=$(id -u) HOST_GID=$(id -g)
docker compose up -d --build
docker compose logs -f modx2 modx3   # дождаться строк «[fetchit] Manager: …»
# MODX 2: http://localhost:8052/, MODX 3: http://localhost:8053/ (admin / FetchItDev2026)
```

Пакет собирается на MODX 2 и ставится на оба сайта так же, как в CI:

```sh
docker compose exec -u www-data -e PKG_DIST=1 modx2 php /extra/_build/build.php
docker compose exec -u www-data modx2 php /extra/_build/ci/install.php /extra/_packages/fetchit-<версия>-<релиз>.transport.zip
docker compose exec -u www-data modx3 php /extra/_build/ci/install.php /extra/_packages/fetchit-<версия>-<релиз>.transport.zip
```

Без `PKG_DIST=1` `build.php` сразу ставит пакет на тот сайт, где его собирают. Для проверки обновлений со старых версий есть чистые сайты без папок репозитория, см. `compose.clean.yml`.

Проверки через HTTP и браузерные тесты на локальном сайте:

```sh
fixtures=$(docker compose exec -T -u www-data modx2 php /extra/_build/ci/fixtures.php)
_build/ci/smoke.sh http://localhost:8052 "$fixtures"
npx playwright install chromium
BASE_URL=http://localhost:8052 FIXTURES="$fixtures" npm run e2e
```

## Как устроено

- **Сниппет** (`core/components/fetchit/elements/snippets/`) выводит чанк формы, ставит ей ключ `data-fetchit` (хеш параметров вызова), конфиг в `data-fetchit-config` и служебные поля защиты, запоминает свои параметры по этому ключу и при обычной отправке формы без JavaScript обрабатывает её сам.
- **`FetchItScript`** запрашивает скрипт для страницы, формы которой появятся позже, и оставляет метку `<!--FetchItScript-->`, которую кешируемый вызов сохраняет в кеше страницы.
- **Плагин** на `OnWebPagePrerender` подключает в `<head>` скрипт с параметрами запуска форм (а для своего класса или файла скрипта ещё и встроенный код, который их запускает), если в этом запросе сработал один из сниппетов или на странице есть метка `FetchItScript`, которую он убирает. Приоритет у него -10, раньше плагинов, сжимающих страницу. Фрагмент без `<head>` и `<body>` ничего не получает.
- **Скрипт** (`src/`, собирается в `assets/components/fetchit/js/`) подхватывает формы с их конфигом, в том числе вставленные позже, отправляет форму на `action.php` с заголовком `X-FetchIt-Action`, решает proof-of-work, получает ответ капчи, выводит ошибки и сообщения, отправляет события.
- **`action.php`** находит параметры формы по ключу, проверяет защиту и вызывает FormIt или ваш сниппет. Ответ на отправку с заголовком `X-FetchIt-Submission` хранится час, чтобы повтор получил его же; редирект во время обработки превращается в успешный ответ с `redirect`.
- **`FetchItGuard`** проверяет токен, лимит, ловушку, proof-of-work, время заполнения и капчу (`FetchItCaptcha`), затем вызывает `OnFetchItBeforeProcess`. Итог каждой отправки он считает по дням для виджета панели управления (`core/components/fetchit/elements/widgets/`). `OnFetchItAfterProcess` вызывает `FetchIt` после обработки.

## Проверки и релизы

CI проверяет каждый PR: синтаксис PHP 7.4–8.4, PHPUnit, линтер, типы, тесты, актуальность собранного JS и то, что он в синтаксисе ES2019, workflow и shell-скрипты, согласованность версий. Затем собирает пакет на MODX 2.8.6, ставит его на MODX 2.8.6 и 3.2.4, в том числе поверх 1.1.3 и 3.1.4, и отправляет формы через HTTP (с анонимными сессиями и без) и из браузера (Playwright): с защитой, proof-of-work, Turnstile и встроенными уведомлениями.

Хранилище в базе проверяется на SQLite в обычном прогоне PHPUnit, а в CI ещё и на MySQL, MariaDB и SQL Server. Локально — на MySQL из `compose.yml`:

    FETCHIT_TEST_DSN='mysql:host=127.0.0.1;port=13352;dbname=modx3' FETCHIT_TEST_USER=root FETCHIT_TEST_PASSWORD=root vendor/bin/phpunit --filter 'DbStoreTest|StoreResolverTest'

Релиз:

1. Поднять версию в `_build/config.inc.php` (и при необходимости `release`, например `alpha` → `pl`) и `core/components/fetchit/model/fetchit.class.php`, в `package.json` и `package-lock.json` через `npm version X.Y.Z --no-git-tag-version`.
2. Добавить раздел `## [X.Y.Z] - ГГГГ-ММ-ДД` в `core/components/fetchit/docs/changelog.txt` и его перевод в `CHANGELOG.ru.md`.
3. Слить это в `master` и запушить тег: `git tag vX.Y.Z && git push origin vX.Y.Z`.

Workflow проверит версию, соберёт пакет, прогонит его на MODX 2 и 3 и только потом создаст GitHub-релиз с пакетом. Заметки к релизу собираются из коммитов `feat`, `fix`, `perf` и `refactor` ([conventional commits](https://www.conventionalcommits.org/ru/)); если таких нет, берётся раздел из changelog.

## Ветки

FetchIt 4 разрабатывается в `master`. Прежние линии больше не развиваются: 1.x для MODX 2 (последний выпуск 1.1.3) осталась в истории `master`, 3.x для MODX 3 (последний выпуск 3.1.4) в ветке `next`.
