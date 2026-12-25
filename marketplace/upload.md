# FetchIt 4.1.0: что и куда загружать

## Пакет

| | |
|---|---|
| Файл | `fetchit-4.1.0-pl.transport.zip` из [релиза v4.1.0](https://github.com/GulomovCreative/FetchIt/releases/tag/v4.1.0) |
| Версия / релиз | `4.1.0` / `pl` |
| Требования | MODX Revolution 2.8+ или 3.x, PHP 7.4+ |

Архив собирает GitHub Actions при публикации релиза. Локальные сборки из `_packages/`
загружать не нужно.

## modstore.pro

Версия 4.1.0-pl и обе карточки опубликованы 26.12.2026, версии до 4.1.0 отключены. Для следующего
выпуска порядок такой: сначала новая версия, потом карточка. История изменений: раздел `4.1.0` из
`CHANGELOG.ru.md` и `core/components/fetchit/docs/changelog.txt`.

Тексты карточки: [`modstore.ru.md`](modstore.ru.md) и [`modstore.en.md`](modstore.en.md).

| Поле формы | Что вставить | Что было до 26.12.2026 |
|------------|--------------|----------------|
| Краткое описание | Формы без перезагрузки страницы, с защитой от спама из коробки. | «Легковесный компонент для обработки и отправки форм с помощью Fetch API» |
| Описание | целиком файл [`modstore.ru.description.html`](modstore.ru.description.html) | описание 4.0.0 |
| Описание (In English) | целиком файл [`modstore.en.description.html`](modstore.en.description.html) | описание 4.0.0 |
| Теги | formit, AjaxForm, формы, fetch, ajax, e-mail, защита от спама, капча, Turnstile, reCAPTCHA, SmartCaptcha, hCaptcha, MODX 3, TypeScript, бесплатный | formit, AjaxForm, формы, e-mail |
| Логотип | `.github/logo/modstore@2x.png`, 640×480 | он же, менять не нужно |
| Документация | https://docs.modx.pro/components/fetchit/ | она же |
| Демо-сайт | https://gulomovcreative.github.io/FetchIt/ru/, в английской карточке без `ru/` | пусто |
| GitHub | https://github.com/GulomovCreative/FetchIt | он же |

Картинка в описании уже лежит на file.modx.pro и вставлена ссылкой, загружать её не нужно.

## extras.modx.com

Версия 4.1.0-pl и карточка загружены 26.12.2026. Для следующей версии нужен «New Release»,
карточка правится отдельно. Текст: [`extras.en.md`](extras.en.md), русский вариант рядом.

| Поле формы | Что вставить |
|------------|--------------|
| Tagline | MODX forms without a page reload, with spam protection built in. |
| Brief Description | раздел «Field: Description» из [`extras.en.md`](extras.en.md) |
| Minimum Version Required | 2.8 |
| Tags | forms, formit, ajax, fetch, spam protection, captcha, turnstile, recaptcha, smartcaptcha, hcaptcha, typescript, modx3, modx2 |
| Screenshots | один баннер `docs/images/extras-en.png` |

## Скриншоты

Все лежат в `docs/images/`, снимки уведомлений пересоздаются `npm run screenshots`. Баннер
`extras-en.png` (1280×853) собран вручную из `site/images/social-en.png`.

| Файл | Размер | Подпись |
|------|--------|---------|
| `notifier-readme-ru.png` / `-en.png` | 2000×1240 | Встроенные уведомления: ошибка и успешная отправка |
| `notifier-desktop-ru.png` / `-en.png` | 2560×1600 | Страница с формой целиком |
| `notifier-mobile-ru.png` / `-en.png` | 780×1328 | Уведомления на телефоне |
| `notifier-dark-ru.png` / `-en.png` | 2560×1600 | Уведомления на тёмной странице |
| `toast-success-*.png`, `toast-error-*.png` | 160 в высоту | Одно уведомление крупно |
