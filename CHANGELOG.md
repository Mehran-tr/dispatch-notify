# Changelog

All notable changes to this project. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/). Each release links to the
architecture decisions (ADRs) behind it.

## [1.0.0] - 2026-12-03

### Added
- **FCM channel** (Android, and iOS through Firebase) over the HTTP v1 API. `FcmSender` is a second
  `ChannelSender`, auto-registered, with no domain or application changes ([ADR-0011](docs/adr/0011-fcm-channel.md)).
- OAuth2 service-account assertion (RS256 via openssl) and a per-worker access-token cache; no Google SDK.
- FCM errors mapped to the existing outcomes: `UNREGISTERED` expires the subscription, quota and
  5xx are retried with `Retry-After`, configuration errors fail permanently.
- Per-client-app Firebase service accounts, encrypted at rest: `app:client-app:configure-fcm` /
  `make fcm`. Optional deployment-wide fallback `FCM_SERVICE_ACCOUNT_FILE`.
- README "Channels" section and an "Adding a channel" guide.
- `CHANGELOG.md`, `CONTRIBUTING.md` (branches, commits, releases), pre-push hook (`make hooks`).

### Fixed
- CI: `bin/console` and the Docker entrypoint were not executable (exit 126), so static analysis
  and tests never ran on GitHub. Every check now runs on each push, even after an earlier one fails.

### Changed
- New dependency: `symfony/http-client`.
- Migration `Version20261202000000` adds `client_apps.fcm_service_account`.

## [0.5.0] - 2026-12-02

### Added
- Batched, concurrent sending: delivery workers take up to 50 messages (Messenger
  `BatchHandlerInterface`) and send them in one concurrent flush ([ADR-0010](docs/adr/0010-throughput-and-observability.md)).
- Prometheus metrics (throughput, queue depth, provider and end-to-end latency, outcomes) on an
  IP-restricted `/metrics`, and a provisioned Grafana dashboard (`make observability`).
- Load test kit: 1M-user / 1.5M-device seeder, simulated push gateway, k6 scenario, and a
  procedure in [docs/load-testing.md](docs/load-testing.md).

## [0.4.0] - 2026-12-01

### Added
- Recipient preferences: muted types and categories, quiet hours in the user's time zone
  (`high` urgency bypasses) ([ADR-0008](docs/adr/0008-preferences-scheduling-and-frequency-caps.md)).
- Scheduling with `sendAt` (up to 30 days) and cancellation until fan-out.
- Per-user daily frequency cap for bulk notifications (Redis).
- Tenant security: HMAC request signing with replay protection, per-app VAPID keys, libsodium
  encryption at rest, per-tenant API rate limit ([ADR-0009](docs/adr/0009-tenant-security.md)).

## [0.3.0] - 2026-11-30

### Added
- Result-based retries: exponential backoff with full jitter, `Retry-After`, 5-attempt budget,
  never past the TTL; dead-letter queue ([ADR-0006](docs/adr/0006-retries-recovery-and-token-hygiene.md)).
- Crash recovery: attempt leases plus a scheduled job that recovers stuck deliveries.
- Dead-token cleanup: 404/410 publishes `DeviceUnreachable` and expires the subscription.
- Separate transactional and bulk delivery lanes.
- Delivery log partitioned monthly on UUIDv7 notification IDs ([ADR-0007](docs/adr/0007-partitioned-delivery-log.md)).

## [0.2.0] - 2026-11-29

### Added
- Notification intake `POST /v1/notifications` with `Idempotency-Key`.
- Transactional outbox on PostgreSQL and idempotent consumers on RabbitMQ ([ADR-0004](docs/adr/0004-outbox-and-idempotent-consumers.md)).
- Fan-out to every active device and the Web Push sender ([ADR-0005](docs/adr/0005-web-push-adapter.md)).
- Notification status and per-device delivery outcomes.

## [0.1.0] - 2026-11-29

### Added
- Modular monolith with hexagonal modules, boundaries enforced by Deptrac ([ADR-0001](docs/adr/0001-modular-monolith-hexagonal.md)).
- Docker Compose stack, CI (PHPStan level max, Deptrac, PHPUnit on PostgreSQL).
- Client apps (tenants) with hashed API keys ([ADR-0003](docs/adr/0003-api-key-authentication.md)).
- Subscription API, upserted by address fingerprint ([ADR-0002](docs/adr/0002-subscription-upsert-by-fingerprint.md)).
- Vue PWA demo client.

[1.0.0]: https://github.com/Mehran-tr/dispatch-notify/compare/v0.5.0...v1.0.0
[0.5.0]: https://github.com/Mehran-tr/dispatch-notify/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Mehran-tr/dispatch-notify/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/Mehran-tr/dispatch-notify/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Mehran-tr/dispatch-notify/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/Mehran-tr/dispatch-notify/releases/tag/v0.1.0
