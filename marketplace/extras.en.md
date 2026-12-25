# FetchIt — extras.modx.com listing (EN)

The text for the fields of the form on extras.modx.com. Pictures are in `docs/images/`,
the logo in `.github/logo/`.

---

## Field: Extra Name

FetchIt

## Field: Logo

> Uploaded as a file in the form, not as a link.

`.github/logo/modstore@2x.png` — 640×480; next to it `modstore.png` 320×240.

## Field: Tagline / Short description

> Up to 64 characters.

MODX forms without a page reload, with spam protection built in.

## Field: Category

Utilities / Forms

## Field: Tags

forms, formit, ajax, fetch, spam protection, captcha, turnstile, recaptcha, smartcaptcha, hcaptcha, typescript, modx3, modx2

## Field: License

GPL-2.0-only

## Field: Supported versions

MODX Revolution 2.8+ and 3.x, PHP 7.4+

---

## Field: Description

> No inline code here: the styles of the site draw backticks around it.

A simple, handy component for AJAX forms on MODX, with spam protection out of the box.

It works with FormIt or with a snippet of your own. No jQuery needed, any markup will do, and chunks can use Fenom.

### Spam protection

It is on right after the install. If you need more, there is a captcha in the settings: Turnstile, reCAPTCHA v3, SmartCaptcha or hCaptcha. A dashboard widget shows how much spam was refused over the week.

### JS API

Every step of a submission has an event. Use them to close a modal, send a goal to analytics, add data of your own or cancel the submission. You can extend the main class, and TypeScript types ship next to the script.

### Notifications

The built-in ones are turned on with one setting. If the site already has its own, such as SweetAlert2 or Bootstrap toasts, they are easy to plug in.

### Modals, pdoPage and caches

Forms loaded over AJAX work without extra code. Sites behind an nginx cache or a CDN have a setting for that.

### Files

The size is checked before sending, and an event feeds a progress bar.

### MODX plugins

One event lets you add a check of your own, another is handy for passing a submission to a CRM.

One package for MODX 2.8 and MODX 3, installs over the older versions.

[Demo](https://gulomovcreative.github.io/FetchIt/) and [documentation](https://docs.modx.pro/en/components/fetchit/)

## Field: Requirements

- MODX Revolution 2.8+ or 3.x (checked on 2.8.6 and 3.2.4)
- PHP 7.4+
- FormIt, when it processes the forms; it is installed with FetchIt
- pdoTools, for form chunks on Fenom or in files

## Field: System settings

All settings are in the `fetchit` namespace: the script and the classes of invalid fields (`fetchit.frontend.*`), the spam protection (`fetchit.protection*`: the fill time, the token lifetime, the limit and its window, trusted proxies, the log, the proof of work) and the captcha (`fetchit.captcha*`: the provider, the keys, the minimum score). The full table is in the documentation.

## Field: Links

- Repository: https://github.com/GulomovCreative/FetchIt
- Documentation: https://docs.modx.pro/components/fetchit/ (in Russian)
- Issues: https://github.com/GulomovCreative/FetchIt/issues

---

## Pictures

| # | File | Caption |
|---|------|---------|
| 1 | `docs/images/extras-en.png` | The banner, 1280×853: the page of the package crops pictures to 3:2 |
