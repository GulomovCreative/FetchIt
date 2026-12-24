# Contributing

Issues and pull requests are welcome in English or Russian.

## Issues

- Report bugs and suggest features through the [issue forms](https://github.com/GulomovCreative/FetchIt/issues/new/choose).
- Report vulnerabilities privately, see [SECURITY.md](SECURITY.md).

## Pull requests

The environment, the local sites, the checks and how the component works are described in [Development](README.md#development) ([на русском](README.ru.md#разработка)).

- Branch off `master` and open the pull request into it.
- Write commit messages as [conventional commits](https://www.conventionalcommits.org/) in English with a capitalized subject: `fix: Check the key of a request`. The release notes are built from them.
- After changing `src/`, run `npm run build` and commit the built files: CI compares them with the sources.
- Add a test for a fix or a new feature.
- Describe a change that users will notice under `## [Unreleased]` in `core/components/fetchit/docs/changelog.txt` and, if you can, in `CHANGELOG.ru.md`. The same goes for `README.md` and `README.ru.md`.
