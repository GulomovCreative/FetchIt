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

**Your visitors never leave the page.** They press Send, and the errors or the thank-you message appear right in the form. No reload, no jQuery, no lost input.

### Why FetchIt

- **Works with the FormIt you know.** Your hooks, validation and emails stay as they are.
- **Stops spam from the first minute.** Protection is on right after the install, with nothing to set up. Need more? Add Turnstile, reCAPTCHA, hCaptcha or SmartCaptcha.
- **Keeps your design.** Any markup, any CSS framework. The form stays an ordinary chunk.
- **Works where forms usually break.** Modals, AJAX-loaded blocks, cached pages, bad connections.
- **Welcomes everyone.** Screen readers announce the errors, and FormIt forms work even without JavaScript.

One free package for MODX 2.8 and MODX 3. Install it and send your first form in a few minutes.

[Try the live demo](https://gulomovcreative.github.io/FetchIt/) or [read the documentation](https://docs.modx.pro/en/components/fetchit/)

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
| 1 | `docs/images/notifier-readme-en.png` | The built-in notifications of FetchIt: an error and a successful submission |
| 2 | `docs/images/notifier-mobile-en.png` | The notifications on a phone |
| 3 | `docs/images/notifier-dark-en.png` | The notifications on a dark page |
