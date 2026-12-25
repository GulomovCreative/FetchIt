<p align="center">
  <a href="https://gulomovcreative.github.io/FetchIt/ru/"><img src="docs/images/readme-ru.png" width="1280" alt="FetchIt: формы на MODX без перезагрузки и с защитой от спама. Три слоя: сверху шаблон, под ним FetchIt, в основании FormIt"></a>
</p>

<p align="center">
  <a href="https://modx.com/"><img src="https://img.shields.io/badge/MODX-2.8%2B%20%7C%203.x-102C53" alt="MODX 2.8+ | 3.x"></a>
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-7.4%2B-777BB4" alt="PHP 7.4+"></a>
  <a href="https://github.com/GulomovCreative/FetchIt/actions/workflows/ci.yml"><img src="https://github.com/GulomovCreative/FetchIt/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPL--2.0-blue" alt="License: GPL-2.0"></a>
</p>

<p align="center">
  <a href="README.md">English</a> | <b>Русский</b>
</p>

<p align="center">
  <a href="https://docs.modx.pro/components/fetchit/">Документация</a> ·
  <a href="https://gulomovcreative.github.io/FetchIt/ru/">Живое демо</a> ·
  <a href="CHANGELOG.ru.md">История изменений</a>
</p>

FetchIt отправляет формы сайта на MODX в фоне: страница не перезагружается, а ошибки и сообщение об успехе появляются в самой форме. Обрабатывает формы [FormIt](https://github.com/Sterc/FormIt) или ваш сниппет.

## Возможности

- **Ваша вёрстка и весь FormIt.** `&hooks`, `&validate`, `&emailTo` и остальные параметры работают как есть, а форма лежит в обычном чанке.
- **[Защита от спама](https://docs.modx.pro/components/fetchit/protection)** включена сразу после установки. Можно добавить proof-of-work и капчу: Turnstile, reCAPTCHA v3, SmartCaptcha или hCaptcha.
- **Без зависимостей.** Не нужны ни jQuery, ни другие библиотеки, а форма с FormIt работает и без JavaScript.
- **[Уведомления](https://docs.modx.pro/components/fetchit/examples/notifications/)**: встроенные или любая библиотека.
- **[Модальные окна, pdoPage, mFilter2](https://docs.modx.pro/components/fetchit/snippets/fetchit#формы-загруженные-позже)**: формы, загруженные позже, работают сами.
- **[События](https://docs.modx.pro/components/fetchit/frontend/events) и [типы TypeScript](https://docs.modx.pro/components/fetchit/frontend/typescript)** для своего кода.

## Установка

FetchIt ставится через Менеджер пакетов из [modx.com](https://extras.modx.com/package/fetchit) или [modstore.pro](https://modstore.pro/packages/utilities/fetchit). FormIt установится вместе с ним.

## Быстрый старт

Вызовите сниппет там, где должна быть форма, обязательно некешируемым:

```modx
[[!FetchIt?
  &form=`myForm.tpl`
  &hooks=`email`
  &emailTo=`info@example.com`
  &validate=`email:email:required`
  &successMessage=`Сообщение отправлено`
]]
```

Чанк `myForm.tpl`:

```html
<form action="[[~[[*id]]]]" method="post">
  <label for="email">Email</label>
  <input type="email" name="email" id="email" value="[[+fi.email]]">
  <span data-error="email">[[+fi.error.email]]</span>

  <button type="submit">Отправить</button>
  <div data-success>[[+fi.successMessage]]</div>
</form>
```

Это всё: скрипт и защита подключатся сами. Дальше: [параметры сниппета](https://docs.modx.pro/components/fetchit/snippets/fetchit), [настройки](https://docs.modx.pro/components/fetchit/settings) и [готовые сценарии](https://docs.modx.pro/components/fetchit/examples/scenarios/).

## Переход на FetchIt 4

FetchIt 4 ставится поверх 1.x и 3.x и сохраняет настройки и чанки. Что может задеть ваш код, описано в [руководстве по обновлению](https://docs.modx.pro/components/fetchit/upgrade).

## Разработка

Как собрать пакет и запустить проверки: [docs/development.ru.md](docs/development.ru.md). Pull request приветствуются, см. [CONTRIBUTING.md](CONTRIBUTING.md).

Если FetchIt вам пригодился, поставьте ему звезду ⭐

## Лицензия

[GPL-2.0](LICENSE)
