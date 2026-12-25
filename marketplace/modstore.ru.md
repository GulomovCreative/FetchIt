# FetchIt — карточка пакета на modstore.pro (RU)

Текст под поля формы пакета. Картинки — из `docs/images/`, логотип — из `.github/logo/`.

---

## Поле: Название

FetchIt

## Поле: Логотип

> Загружается файлом в форму, не ссылкой.

`.github/logo/modstore@2x.png` — 640×480; рядом `modstore.png` 320×240.

## Поле: Краткое описание

> До 85 символов. Выводится в списке дополнений.

Формы без перезагрузки страницы, с защитой от спама из коробки.

## Поле: Категория

Утилиты (`utilities`)

## Поле: Теги

formit, AjaxForm, формы, fetch, ajax, e-mail, защита от спама, капча, Turnstile, reCAPTCHA, SmartCaptcha, hCaptcha, MODX 3, TypeScript, бесплатный

## Поле: Цена

Бесплатно (GPL-2.0)

---

## Поле: Полное описание

> **modstore принимает HTML, а не markdown.** Готовый к вставке вариант — в файле
> [`modstore.ru.description.html`](modstore.ru.description.html); он собирается из этого
> раздела командой `node marketplace/build.mjs`. Правьте markdown, html пересоздавайте.

![FetchIt: формы MODX без перезагрузки страницы, с защитой от спама](https://file.modx.pro/files/e/2/4/e2476024387bf0cb5f786bf6e9473536.png)

Простой и удобный компонент для AJAX-форм на MODX, с защитой от спама из коробки.

Работает в связке с FormIt или с вашим сниппетом. jQuery не нужен, вёрстка любая, чанки можно писать на Fenom.

```
[[!FetchIt?
  &form=`myForm.tpl`
  &hooks=`email`
  &emailTo=`info@example.com`
  &validate=`name:required,email:email:required`
  &successMessage=`Сообщение отправлено`
]]
```

### Защита от спама

Включена сразу после установки. Если её не хватит, в настройках есть капча: Turnstile, reCAPTCHA v3, SmartCaptcha и hCaptcha. Сколько спама отсеялось за неделю, видно в виджете на главной странице админки.

### JS API

На каждый этап отправки есть своё событие: `fetchit:before`, `fetchit:success`, `fetchit:error` и другие. Через них удобно закрывать модалку, отправлять цель в Метрику, добавлять свои данные или отменять отправку. Класс `FetchIt` можно расширить, типы TypeScript лежат рядом со скриптом.

### Уведомления

Встроенные включаются одной настройкой. Если на сайте уже есть свои, например SweetAlert2 или тосты Bootstrap, их легко подключить через `FetchIt.Message`.

### Модалки, pdoPage и кеш

Формы, подгруженные через AJAX, работают без дополнительного кода. Для сайтов за nginx-кешем или CDN есть отдельная настройка.

### Файлы

Размер проверяется ещё до отправки, а для полосы загрузки есть событие `fetchit:progress`.

### Плагины MODX

`OnFetchItBeforeProcess` позволяет добавить свою проверку, а `OnFetchItAfterProcess` пригодится, чтобы передать заявку в CRM.

Один пакет для MODX 2.8 и MODX 3, ставится поверх старых версий.

[Демо](https://gulomovcreative.github.io/FetchIt/ru/) и [документация](https://docs.modx.pro/components/fetchit/)

---

## Поле: Требования

- MODX Revolution 2.8+ или 3.x (проверено на 2.8.6 и 3.2.4)
- PHP 7.4+
- FormIt — если формы обрабатывает он; ставится вместе с FetchIt
- pdoTools — для чанков форм на Fenom или в файлах

## Поле: Системные настройки

Все настройки в пространстве имён `fetchit`.

| Ключ | По умолчанию | Описание |
|------|--------------|----------|
| `fetchit.frontend.js` | `[[+assetsUrl]]js/fetchit.js` | Скрипт компонента; рядом лежит минифицированный `js/fetchit.min.js` |
| `fetchit.frontend.js.classname` | `FetchIt` | Класс, обрабатывающий формы, если штатный расширен |
| `fetchit.frontend.input.invalid.class` | `is-invalid` | Класс поля с ошибкой |
| `fetchit.frontend.custom.invalid.class` | | Класс для элементов `data-custom` поля с ошибкой |
| `fetchit.frontend.default.notifier` | `Нет` | Показывать ответы встроенными уведомлениями |
| `fetchit.page_cache` | `Нет` | Страницы с формами отдаёт полностраничный кеш |
| `fetchit.protection` | `Да` | Защита от спама; выключать только для отладки |
| `fetchit.protection.secret` | случайный | Ключ подписи токенов, генерируется при установке |
| `fetchit.protection.min_time` | `3` | Минимальное время заполнения, секунды; 0 отключает |
| `fetchit.protection.token_ttl` | `86400` | Сколько секунд страница с формой остаётся действительной |
| `fetchit.protection.rate_limit` | `10` | Отправок формы с одного адреса за окно; 0 отключает |
| `fetchit.protection.rate_window` | `600` | Окно лимита, секунды |
| `fetchit.protection.store` | `files` | Где хранить состояние защиты: `files` или `db`, таблица, общая для нескольких серверов |
| `fetchit.protection.log` | `1` | Лог защиты: 0 ничего, 1 проблемы, 2 каждый отказ |
| `fetchit.protection.proxies` | | Доверенные прокси и CDN: IP или CIDR через запятую |
| `fetchit.protection.ip_header` | `X-Forwarded-For` | Заголовок с адресом посетителя от доверенного прокси |
| `fetchit.protection.pow` | `0` | Сложность доказательства работы в битах; 0 отключает, максимум 24 |
| `fetchit.captcha` | | `turnstile`, `recaptcha`, `smartcaptcha` или `hcaptcha`; пусто — без капчи |
| `fetchit.captcha.site_key` | | Ключ сайта из кабинета провайдера |
| `fetchit.captcha.secret_key` | | Секретный ключ провайдера |
| `fetchit.captcha.min_score` | `0.5` | reCAPTCHA v3: минимальная оценка, от 0 до 1 |

## Поле: Ссылки

- Документация: https://docs.modx.pro/components/fetchit/
- Демо-сайт: https://gulomovcreative.github.io/FetchIt/ru/
- Репозиторий: https://github.com/GulomovCreative/FetchIt
- Лицензия: GPL-2.0
- In English: описание из [`modstore.en.md`](modstore.en.md)
