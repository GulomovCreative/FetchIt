# Security policy

## Supported versions

Security fixes go into the latest 4.x release. The 1.x and 3.x lines are no longer developed: [upgrade to FetchIt 4](README.md#upgrading-to-fetchit-4).

## Reporting a vulnerability

Please do not open a public issue. [Report the vulnerability privately](https://github.com/GulomovCreative/FetchIt/security/advisories/new) on GitHub, in English or Russian.

Include the versions of FetchIt, MODX and PHP, the steps to reproduce the problem and what an attacker gains from it. The snippet call and the FetchIt system settings help too, but remove the secrets first (`fetchit.protection.secret`, `fetchit.captcha.secret_key`).
