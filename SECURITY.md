# Security policy

## Supported versions

Security fixes are made for the latest minor release of the current major
version of `jonasarts/phpqrcode-bundle` and shipped as a new patch release.

| Version           | Supported                              |
|-------------------|----------------------------------------|
| 8.x, latest minor | yes                                    |
| 8.x, older minor  | no (update to the latest 8.x minor)    |
| < 8.0             | no                                     |

## Reporting a vulnerability

Please do **not** report a security vulnerability in a public GitHub issue,
pull request or discussion.

Send the report by e-mail to **symfony@jonasarts.com**, with:

- the affected version(s) of `jonasarts/phpqrcode-bundle` (and of PHP / Symfony, if
  relevant),
- a description of the vulnerability and its impact,
- the steps or a minimal example to reproduce it.

You get an answer once the report has been reviewed. A confirmed vulnerability
is fixed in a new patch release and documented in the
[change log](CHANGELOG.md); please keep it confidential until that release is
published. A vulnerability in a dependency (Symfony, or another library this
bundle requires) belongs to that project: report it there.
