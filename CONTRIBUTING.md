# Contributing

## Setup

```bash
make up && make test-db
make hooks      # runs `make qa` before every push, so CI failures show up locally first
```

`make qa` is exactly what CI runs: php-cs-fixer, PHPStan (level max), Deptrac, PHPUnit.

## Branches

One branch per piece of work, cut from `main`: `type/vX.Y-short-desc`.

| Type | For | Example |
|---|---|---|
| `feat` | New behaviour | `feat/v1.1-apns-channel` |
| `fix` | Bug fix | `fix/v1.0-fcm-token-refresh` |
| `refactor` | Same behaviour, better code | `refactor/v1.1-delivery-handler` |
| `test` | Tests only | `test/v1.0-fcm-error-cases` |
| `docs` | Documentation only | `docs/v1.0-final-docs` |
| `chore` | Tooling, dependencies | `chore/v1.0-bump-symfony` |
| `ci` | Pipeline | `ci/v1.0-cache-composer` |

## Commits

[Conventional Commits](https://www.conventionalcommits.org/): `feat(delivery): add FCM sender`.
The scope is the module (`client-app`, `subscription`, `notification`, `delivery`, `preference`,
`shared`) or `ci` / `docs`.

## Pull requests

- CI must be green. Protect `main` with required status checks (Settings → Branches) so a red PR cannot be merged.
- A design decision gets an ADR in `docs/adr/` (context, decision, consequences).
- User-visible changes go under `## [Unreleased]` in `CHANGELOG.md`.

## Releases

Merge to `main`, move `Unreleased` to the new version in `CHANGELOG.md`, then:

```bash
git tag -a v1.1.0 -m "v1.1.0" && git push origin v1.1.0
```

## Architecture rules

Modules talk only through `src/Shared/Application/Contract`. Domain code has no framework
imports. Deptrac fails the build otherwise. A new delivery channel is one `ChannelSender`
(see "Adding a channel" in the README).
