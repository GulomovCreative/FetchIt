# FetchIt — modstore.pro package page (EN)

The text for the fields of the package form. Pictures are in `docs/images/`, the logo in
`.github/logo/`.

---

## Field: Name

FetchIt

## Field: Logo

> Uploaded as a file in the form, not as a link.

`.github/logo/modstore@2x.png` — 640×480; next to it `modstore.png` 320×240.

## Field: Short description

> Up to 85 characters. Shown in the list of extras.

Forms without a page reload, protected from spam out of the box.

## Field: Category

Utilities (`utilities`)

## Field: Tags

formit, AjaxForm, forms, fetch, ajax, e-mail, spam protection, captcha, Turnstile, reCAPTCHA, SmartCaptcha, hCaptcha, MODX 3, TypeScript, free

## Field: Price

Free (GPL-2.0)

---

## Field: Full description

> **modstore takes HTML, not markdown.** The version ready to paste is in
> [`modstore.en.description.html`](modstore.en.description.html); it is built from this
> section with `node marketplace/build.mjs`. Edit the markdown, rebuild the html.

![FetchIt: spam-protected MODX forms without page reloads](https://file.modx.pro/files/d/f/e/dfe0c97641a36aaaeb57f26a7ea5f537.png)

A simple, handy component for AJAX forms on MODX, with spam protection out of the box.

It works with FormIt or with a snippet of your own. No jQuery needed, any markup will do, and chunks can use Fenom.

```
[[!FetchIt?
  &form=`myForm.tpl`
  &hooks=`email`
  &emailTo=`info@example.com`
  &validate=`name:required,email:email:required`
  &successMessage=`Your message has been sent`
]]
```

### Spam protection

It is on right after the install. If you need more, there is a captcha in the settings: Turnstile, reCAPTCHA v3, SmartCaptcha or hCaptcha. A dashboard widget shows how much spam was refused over the week.

### JS API

Every step of a submission has an event: `fetchit:before`, `fetchit:success`, `fetchit:error` and others. Use them to close a modal, send a goal to analytics, add data of your own or cancel the submission. You can extend the `FetchIt` class, and TypeScript types ship next to the script.

### Notifications

The built-in ones are turned on with one setting. If the site already has its own, such as SweetAlert2 or Bootstrap toasts, plug them in through `FetchIt.Message`.

### Modals, pdoPage and caches

Forms loaded over AJAX work without extra code. Sites behind an nginx cache or a CDN have a setting for that.

### Files

The size is checked before sending, and the `fetchit:progress` event feeds a progress bar.

### MODX plugins

`OnFetchItBeforeProcess` lets you add a check of your own, and `OnFetchItAfterProcess` is handy for passing a submission to a CRM.

One package for MODX 2.8 and MODX 3, installs over the older versions.

[Demo](https://gulomovcreative.github.io/FetchIt/) and [documentation](https://docs.modx.pro/en/components/fetchit/)

---

## Field: Requirements

- MODX Revolution 2.8+ or 3.x (checked on 2.8.6 and 3.2.4)
- PHP 7.4+
- FormIt, when it processes the forms; it is installed with FetchIt
- pdoTools, for form chunks on Fenom or in files

## Field: System settings

All settings are in the `fetchit` namespace.

| Key | Default | What it does |
|-----|---------|--------------|
| `fetchit.frontend.js` | `[[+assetsUrl]]js/fetchit.js` | The script of the component; the minified `js/fetchit.min.js` is next to it |
| `fetchit.frontend.js.classname` | `FetchIt` | The class that handles the forms, when the bundled one is extended |
| `fetchit.frontend.input.invalid.class` | `is-invalid` | The class of an invalid field |
| `fetchit.frontend.custom.invalid.class` | | The class for the `data-custom` elements of an invalid field |
| `fetchit.frontend.default.notifier` | `No` | Show the answers as the built-in notifications |
| `fetchit.page_cache` | `No` | A full-page cache serves the pages with forms |
| `fetchit.protection` | `Yes` | Spam protection; turn it off only for debugging |
| `fetchit.protection.secret` | random | The key that signs the tokens, generated at install |
| `fetchit.protection.min_time` | `3` | The minimum fill time, seconds; 0 turns it off |
| `fetchit.protection.token_ttl` | `86400` | How many seconds a page with a form stays valid |
| `fetchit.protection.rate_limit` | `10` | Submissions of a form from one address within the window; 0 turns it off |
| `fetchit.protection.rate_window` | `600` | The window of the limit, seconds |
| `fetchit.protection.store` | `files` | Where the state of the protection is kept: `files` or `db`, a table shared by several servers |
| `fetchit.protection.log` | `1` | The log of the protection: 0 nothing, 1 problems, 2 every refusal |
| `fetchit.protection.proxies` | | Trusted proxies and CDNs: IPs or CIDR ranges separated by commas |
| `fetchit.protection.ip_header` | `X-Forwarded-For` | The header with the visitor's address from a trusted proxy |
| `fetchit.protection.pow` | `0` | The difficulty of the proof of work, bits; 0 turns it off, 24 at most |
| `fetchit.captcha` | | `turnstile`, `recaptcha`, `smartcaptcha` or `hcaptcha`; empty for none |
| `fetchit.captcha.site_key` | | The site key from the provider's dashboard |
| `fetchit.captcha.secret_key` | | The secret key of the provider |
| `fetchit.captcha.min_score` | `0.5` | reCAPTCHA v3: the minimum score, from 0 to 1 |

## Field: Links

- Documentation: https://docs.modx.pro/en/components/fetchit/
- Demo site: https://gulomovcreative.github.io/FetchIt/
- Repository: https://github.com/GulomovCreative/FetchIt
- License: GPL-2.0
