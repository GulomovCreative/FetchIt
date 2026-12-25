# Contributing

Issues and pull requests are welcome in English or Russian.

## Issues

- Report bugs and suggest features through the [issue forms](https://github.com/GulomovCreative/FetchIt/issues/new/choose).
- Report vulnerabilities privately, see [SECURITY.md](SECURITY.md).

## Pull requests

The environment, the local sites, the checks and how the component works are described in [Development](docs/development.md) ([на русском](docs/development.ru.md)).

- Branch off `master` and open the pull request into it.
- Write commit messages as [conventional commits](https://www.conventionalcommits.org/) in English with a capitalized subject: `fix: Check the key of a request`. The release notes are built from the `feat`, `fix`, `perf` and `refactor` commits.
- After changing `src/`, run `npm run build` and commit the built files: CI compares them with the sources.
- Add a test for a fix or a new feature.
- Describe a change that users will notice in `core/components/fetchit/docs/changelog.txt` under `## [Unreleased]` and, if you can, in `CHANGELOG.ru.md` under `## [Не выпущено]`. Add the section at the top if there is none.
- If the change affects what the README or [docs/development.md](docs/development.md) describes, update them and, if you can, their Russian versions. The user documentation lives in [modx-pro/Docs](https://github.com/modx-pro/Docs).
