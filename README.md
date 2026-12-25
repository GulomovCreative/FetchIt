<p align="center">
  <a href="https://gulomovcreative.github.io/FetchIt/"><img src="docs/images/readme-en.png" width="1280" alt="FetchIt: spam-protected MODX forms without page reloads. Three layers: the template on top, FetchIt under it, FormIt at the base"></a>
</p>

<p align="center">
  <a href="https://modx.com/"><img src="https://img.shields.io/badge/MODX-2.8%2B%20%7C%203.x-102C53" alt="MODX 2.8+ | 3.x"></a>
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-7.4%2B-777BB4" alt="PHP 7.4+"></a>
  <a href="https://github.com/GulomovCreative/FetchIt/actions/workflows/ci.yml"><img src="https://github.com/GulomovCreative/FetchIt/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPL--2.0-blue" alt="License: GPL-2.0"></a>
</p>

<p align="center">
  <b>English</b> | <a href="README.ru.md">Русский</a>
</p>

<p align="center">
  <a href="https://docs.modx.pro/en/components/fetchit/">Documentation</a> ·
  <a href="https://gulomovcreative.github.io/FetchIt/">Live demo</a> ·
  <a href="core/components/fetchit/docs/changelog.txt">Changelog</a>
</p>

FetchIt sends the forms of a MODX site in the background: the page stays open, and the errors and the success message appear in the form itself. The forms are processed by [FormIt](https://github.com/Sterc/FormIt) or a snippet of your own.

## Features

- **Your markup, all of FormIt.** `&hooks`, `&validate`, `&emailTo` and the rest work as they are, and the form is an ordinary chunk.
- **[Spam protection](https://docs.modx.pro/en/components/fetchit/protection)** is on right after the install. A proof of work and a captcha (Turnstile, reCAPTCHA v3, SmartCaptcha, hCaptcha) can be added.
- **No dependencies.** No jQuery and no other libraries, and a FormIt form also works without JavaScript.
- **[Notifications](https://docs.modx.pro/en/components/fetchit/examples/notifications/)**: the built-in ones or any library.
- **[Modals, pdoPage, mFilter2](https://docs.modx.pro/en/components/fetchit/snippets/fetchit#forms-loaded-later)**: forms loaded later just work.
- **[Events](https://docs.modx.pro/en/components/fetchit/frontend/events) and [TypeScript types](https://docs.modx.pro/en/components/fetchit/frontend/typescript)** for code of your own.

## Installation

Install FetchIt in the Package Manager from [modx.com](https://extras.modx.com/package/fetchit) or [modstore.pro](https://modstore.pro/packages/utilities/fetchit). FormIt is installed with it.

## Quick start

Call the snippet where the form should be, always uncached:

```modx
[[!FetchIt?
  &form=`myForm.tpl`
  &hooks=`email`
  &emailTo=`info@example.com`
  &validate=`email:email:required`
  &successMessage=`Message sent`
]]
```

The `myForm.tpl` chunk:

```html
<form action="[[~[[*id]]]]" method="post">
  <label for="email">Email</label>
  <input type="email" name="email" id="email" value="[[+fi.email]]">
  <span data-error="email">[[+fi.error.email]]</span>

  <button type="submit">Send</button>
  <div data-success>[[+fi.successMessage]]</div>
</form>
```

That is all: the script and the protection are added by themselves. Next: [the properties of the snippet](https://docs.modx.pro/en/components/fetchit/snippets/fetchit), [the settings](https://docs.modx.pro/en/components/fetchit/settings) and [ready-made scenarios](https://docs.modx.pro/en/components/fetchit/examples/scenarios/).

## Upgrading to FetchIt 4

FetchIt 4 installs over 1.x and 3.x and keeps the settings and chunks. What may affect your code is in [the upgrade guide](https://docs.modx.pro/en/components/fetchit/upgrade).

## Development

How to build the package and run the checks: [docs/development.md](docs/development.md). Pull requests are welcome, see [CONTRIBUTING.md](CONTRIBUTING.md).

If FetchIt is useful to you, give it a star ⭐

## License

[GPL-2.0](LICENSE)
