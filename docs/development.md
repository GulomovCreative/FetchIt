# Development

**English** | [Русский](development.ru.md)

## Environment

You need Node.js 22.22+, 24.15+ or 26+ (the CI version is in `.node-version`), PHP 7.4+ with Composer, and Docker.

```sh
npm ci && composer install

npm run build        # src/ → assets/components/fetchit/js/: the ES2019 script and fetchit.d.ts
npm run check:syntax # the built script parses as ES2019
npm run lint         # oxlint
npm run typecheck    # tsc: the code, and the built public types as a site sees them (tests/types, after npm run build)
npm test             # Vitest
vendor/bin/phpunit   # PHPUnit
npm run screenshots  # screenshots of the notifications in docs/images/, after changing their styles
npm run logo         # the logo, the square mark, the pictures for modstore.pro and extras.modx.com and the social previews in .github/logo/ (needs the network for Google Fonts)
```

## Local sites

Two sites, MODX 2.8.6 on PHP 7.4 and MODX 3.2.4 on PHP 8.3. The component directories of the repository are mounted in both, so changes to PHP and the built JS show at once. Changes in `src/` show after `npm run build`.

```sh
# if your uid/gid are not 1000: export HOST_UID=$(id -u) HOST_GID=$(id -g)
docker compose up -d --build
docker compose logs -f modx2 modx3   # wait for "[fetchit] Manager: …"
# MODX 2: http://localhost:8052/, MODX 3: http://localhost:8053/ (admin / FetchItDev2026)
```

The package is built on MODX 2 and installed on both sites the same way CI does it:

```sh
docker compose exec -u www-data -e PKG_DIST=1 modx2 php /extra/_build/build.php
docker compose exec -u www-data modx2 php /extra/_build/ci/install.php /extra/_packages/fetchit-<version>-<release>.transport.zip
docker compose exec -u www-data modx3 php /extra/_build/ci/install.php /extra/_packages/fetchit-<version>-<release>.transport.zip
```

Without `PKG_DIST=1`, `build.php` also installs the package on the site it is built on. To check upgrades from earlier versions there are clean sites without the directories of the repository, see `compose.clean.yml`.

HTTP checks and browser tests on a local site:

```sh
fixtures=$(docker compose exec -T -u www-data modx2 php /extra/_build/ci/fixtures.php)
_build/ci/smoke.sh http://localhost:8052 "$fixtures"
npx playwright install chromium
BASE_URL=http://localhost:8052 FIXTURES="$fixtures" npm run e2e
```

## How it works

- **The snippet** (`core/components/fetchit/elements/snippets/`) outputs the chunk of the form, gives it the `data-fetchit` key (a hash of the call's properties), its config in `data-fetchit-config` and the service fields of the protection, stores its properties under that key, and processes a form sent without JavaScript itself.
- **`FetchItScript`** asks for the script on a page whose forms come later, and leaves the `<!--FetchItScript-->` marker, which a cached call keeps in the cached page.
- **The plugin** on `OnWebPagePrerender` adds the script with the options it starts the forms with to `<head>` (and, for a class or a script file of the site, the inline code that starts them) when either snippet ran in the request or the page has the marker of `FetchItScript`, which it takes out. It runs at priority -10, before plugins that minify the page. A fragment without `<head>` and `<body>` gets nothing.
- **The script** (`src/`, built into `assets/components/fetchit/js/`) picks up the forms with their config, also those inserted later, sends the form to `action.php` with an `X-FetchIt-Action` header, solves the proof of work, gets the captcha's answer, shows the errors and messages, and dispatches the events.
- **`action.php`** finds the properties of the form by its key, checks the protection and runs FormIt or your snippet. The answer to a submission with an `X-FetchIt-Submission` header is kept for an hour, so a retry gets the same one; a redirect during processing becomes a successful answer with `redirect`.
- **`FetchItGuard`** checks the token, the limit, the trap, the proof of work, the fill time and the captcha (`FetchItCaptcha`), then fires `OnFetchItBeforeProcess`. It counts the outcome of each submission by day for the dashboard widget (`core/components/fetchit/elements/widgets/`). `OnFetchItAfterProcess` is fired by `FetchIt` after the processing.

## Checks and releases

CI checks every PR: PHP syntax on 7.4 to 8.4, PHPUnit, the linter, the types, the tests, that the committed JS matches `src/` and has ES2019 syntax, the workflows and shell scripts, and that the versions agree. Then it builds the package on MODX 2.8.6, installs it on MODX 2.8.6 and 3.2.4, over 1.1.3 and 3.1.4 too, and sends forms over HTTP (with anonymous sessions and without) and from a browser (Playwright): with the protection, a proof of work, Turnstile and the built-in notifications.

The database store is tested on SQLite in the usual PHPUnit run, and in CI on MySQL, MariaDB and SQL Server too. Locally, on the MySQL from `compose.yml`:

    FETCHIT_TEST_DSN='mysql:host=127.0.0.1;port=13352;dbname=modx3' FETCHIT_TEST_USER=root FETCHIT_TEST_PASSWORD=root vendor/bin/phpunit --filter 'DbStoreTest|StoreResolverTest'

To release:

1. Raise the version in `_build/config.inc.php` (and `release` when needed, `alpha` → `pl` for example) and `core/components/fetchit/model/fetchit.class.php`, and in `package.json` and `package-lock.json` with `npm version X.Y.Z --no-git-tag-version`.
2. Add a `## [X.Y.Z] - YYYY-MM-DD` section to `core/components/fetchit/docs/changelog.txt`, and its Russian translation to `CHANGELOG.ru.md`.
3. Merge it into `master` and push a tag: `git tag vX.Y.Z && git push origin vX.Y.Z`.

The workflow checks the version, builds the package, runs it on MODX 2 and 3, and only then creates the GitHub release with the package. The release notes come from the `feat`, `fix`, `perf` and `refactor` commits ([conventional commits](https://www.conventionalcommits.org/)); when there are none, from the changelog section.

## Branches

FetchIt 4 is developed in `master`. The earlier lines are no longer developed: 1.x for MODX 2 (last release 1.1.3) stays in the history of `master`, 3.x for MODX 3 (last release 3.1.4) in the `next` branch.
