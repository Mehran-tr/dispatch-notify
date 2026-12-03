# Dispatch Notify

[![CI](https://github.com/Mehran-tr/dispatch-notify/actions/workflows/ci.yml/badge.svg)](https://github.com/Mehran-tr/dispatch-notify/actions/workflows/ci.yml)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777bb4)
![Symfony 7.4 LTS](https://img.shields.io/badge/Symfony-7.4%20LTS-black)
![PHPStan level max](https://img.shields.io/badge/PHPStan-level%20max-brightgreen)

A multi-tenant **push notification service** built with Symfony. Client applications call one API to
notify a user; the service handles devices, fan-out, delivery, and per-device outcomes.

Designed for **1M users** (≈1.5M devices), built as a **modular monolith** with **hexagonal
architecture** inside each module, and with architecture rules enforced in CI.

> Status: **v1.0**. Browsers (Web Push) and Android/iOS (FCM) behind one API, with an outbox,
> idempotent delivery, retries, crash recovery, dead-token cleanup, user preferences, scheduling,
> per-tenant security, concurrent batched sending, metrics and a load-test kit.
> See the [changelog](CHANGELOG.md).

**Contents:** [Architecture](#architecture) · [Getting started](#getting-started) · [API](#api) ·
[Channels](#channels) · [Quality gates](#quality-gates) · [Observability](#observability) ·
[Load test](#load-test) · [Operations](#operations) · [Known limits](#known-limits) · [Design decisions](#design-decisions)

---

## Architecture

```mermaid
flowchart LR
    CA[Client app backend] -- "POST /v1/notifications<br/>X-Api-Key, Idempotency-Key" --> API[HTTP API]
    API -- "1 transaction" --> DB[(PostgreSQL<br/>notifications · outbox · events<br/>deliveries partitioned by month)]
    DB -- "LISTEN/NOTIFY" --> OW[worker-outbox<br/>fan-out · events · schedule]
    OW -- "1 msg per device" --> MQ{{RabbitMQ<br/>deliveries · deliveries_bulk<br/>+ delay queues}}
    MQ --> DW[worker-deliveries ×N<br/>transactional first]
    DW -- "claim → send → record" --> DB
    DW -. "retry n+1, delayed" .-> MQ
    DW -- "Web Push: VAPID + aes128gcm" --> PS[Browser push services<br/>Google / Mozilla / Apple]
    PS --> B[Browser service worker]
    DW -- "FCM HTTP v1 + OAuth2" --> FCM[Firebase Cloud Messaging]
    FCM --> M[Android / iOS app]
    DW -- "410 / UNREGISTERED → DeviceUnreachable" --> DB
    OW -- "every minute: recover stuck deliveries" --> DB
```

**Why it is built this way**

| Concern | Design |
|---|---|
| A crash should lose nothing and create no phantom notifications | **Transactional outbox**: the fan-out job is inserted in the same DB transaction as the notification ([ADR-0004](docs/adr/0004-outbox-and-idempotent-consumers.md)) |
| Client retries must not double-send | `Idempotency-Key` header; a replay returns the original `202` with `Idempotent-Replayed: true`, and the same key with a different body returns `422` |
| Queue redelivery must not double-send | **Idempotent consumers**: fan-out is a no-op once dispatched, and each delivery claims a row unique on `(notification, device)` |
| A slow push service must not exhaust DB connections | The provider HTTP call runs *between* two short transactions, never inside one |
| "Device gone" vs "provider down" need different handling | `SendResult` is `sent`, `permanent` or `transient` ([ADR-0005](docs/adr/0005-web-push-adapter.md)) |
| A provider outage must not become a retry storm | Exponential backoff with **full jitter**, `Retry-After` respected, 5-attempt budget, never past the TTL ([ADR-0006](docs/adr/0006-retries-recovery-and-token-hygiene.md)) |
| A crashed worker must not lose a delivery | Attempts hold a 5-minute lease; a scheduled job recovers expired leases and lost retry messages |
| Dead subscriptions must not waste provider calls | 404/410 publishes `DeviceUnreachable` (outbox) and the device is expired; re-registering reactivates it |
| A 1.5M-device campaign must not delay an OTP | `category: bulk` uses its own queue, and workers drain the transactional queue first |
| Users decide what they get, and when | Mute types/categories, quiet hours in their own time zone (`high` urgency bypasses), evaluated when the notification is due ([ADR-0008](docs/adr/0008-preferences-scheduling-and-frequency-caps.md)) |
| "Send at 09:00", and "never mind" | `sendAt` (≤ 30 days) waits in the outbox; `DELETE` cancels until fan-out |
| No campaign spam | Bulk frequency cap per user per day (Redis); transactional never capped |
| A leaked API key must not be enough | HMAC request signing with replay guard; mandatory per app ([ADR-0009](docs/adr/0009-tenant-security.md)) |
| Tenants must not affect each other | Own VAPID keys per app (encrypted at rest), per-tenant API rate limit |
| 80M delivery rows per month must not bloat the DB | Monthly partitions keyed on UUIDv7 `notification_id`, so the idempotency index stays enforceable; retention is `DROP TABLE` ([ADR-0007](docs/adr/0007-partitioned-delivery-log.md)) |
| Android and iOS, not only browsers | FCM HTTP v1 sender added as one `ChannelSender`, auto-registered, with **no domain or application changes** ([ADR-0011](docs/adr/0011-fcm-channel.md)) |
| Throughput scales with load | Workers take batches of 50 and send them **concurrently** (one round-trip per batch, not per message); stateless API; `worker-deliveries` scales horizontally ([ADR-0010](docs/adr/0010-throughput-and-observability.md)) |
| You can't run what you can't see | Prometheus metrics (throughput, queue depth, provider and end-to-end latency, error outcomes) and a provisioned Grafana dashboard |
| "Designed for 1M users" must be checkable | k6 load test against 1M seeded users / 1.5M devices with a simulated push service ([docs/load-testing.md](docs/load-testing.md)) |

### Modules

| Module | Owns | Talks to others via |
|---|---|---|
| `ClientApp` | Tenants, API keys, request signing, per-app VAPID keys, secrets at rest | publishes `VapidKeyProvider` |
| `Subscription` | Devices / push addresses per user, expiry of dead devices | publishes `DeviceDirectory`; consumes `DeviceUnreachable` |
| `Notification` | Intake, idempotency, scheduling, cancel, fan-out decisions, frequency cap, lanes | publishes `NotificationRenderer`; uses `DeviceDirectory`, `RecipientPreferences`, `DeliveryStatusReader`; emits `DeliverToDevice` |
| `Delivery` | Sending, retries, recovery, outcomes, channel adapters, delivery-log partitions | publishes `DeliveryStatusReader`; consumes `DeliverToDevice`; emits `DeviceUnreachable` |
| `Preference` | Mute rules, quiet hours, time zones per user | publishes `RecipientPreferences` |
| `Shared` | IDs, bus/transaction ports, **published contracts**, error handling, rate limiting | — |

```
src/<Module>/
├── Domain/          entities, value objects, ports: no framework code
├── Application/     one folder per use case: Command/Query/Message + Handler
├── Infrastructure/  Doctrine adapters, XML mappings, channel adapters, contract adapters
└── UI/              HTTP controllers, CLI commands (thin)
```

Modules never import each other. Every cross-module call goes through an interface in
`src/Shared/Application/Contract`. **Deptrac** enforces both the module and the layer rules in CI.

### Capacity model

| Assumption | Value |
|---|---|
| Users / devices | 1M / ~1.5M subscriptions |
| Transactional sends | ~1.5M/day ≈ 20/s avg, **~200/s peak** → outbox on PostgreSQL is ample |
| Broadcast | 1.5M deliveries in 10 min ≈ **2,500/s** → RabbitMQ + horizontally scaled workers |
| Delivery rows | ~80M/month → monthly partitions + 90-day retention |

## Getting started

Requirements: Docker + Docker Compose, `make`. If Docker Hub is not reachable from your network,
copy `.env.docker.dist` to `.env.docker` and point the image names at your registry mirror.

```bash
make up                         # API :8080, workers, PostgreSQL, RabbitMQ (:15672), Redis, client :5173
make client-app name=demo       # prints the API key, signing secret and VAPID public key once
```

1. Each client app gets its own VAPID key pair, so there's nothing to configure for Web Push. Set a
   real `VAPID_SUBJECT` (`mailto:you@example.com`) in `.env.local`. For production, also set
   `APP_ENCRYPTION_KEY` (`make encryption-key`).

   For Android/iOS, download the Firebase service account key to `var/fcm-key.json` and run
   `make fcm app=<client-app-id> key=var/fcm-key.json` (see [Channels](#channels)).

   Behind a proxy? See [Docker behind a proxy](docs/docker-behind-proxy.md).
2. `cp client/.env.example client/.env.local`, paste the API key, then run `docker compose restart client`.
3. Open http://localhost:5173, click **Enable notifications**, then **Send test push**.

## API

All `/v1` endpoints require `X-Api-Key`. Errors use [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457)
`application/problem+json`.

| Method | Path | Description |
|---|---|---|
| `POST` | `/v1/notifications` | Notify a user on all their devices. Returns `202` with a `Location` header |
| `GET` | `/v1/notifications/{id}` | Status, summary and per-device delivery outcomes |
| `POST` | `/v1/subscriptions` | Register or renew a device. Returns `201` if new, `200` if renewed |
| `DELETE` | `/v1/notifications/{id}` | Cancel a scheduled or deferred notification. Returns `204`, or `409` once dispatched |
| `DELETE` | `/v1/subscriptions/{id}` | Revoke a device. Returns `204` |
| `GET` / `PUT` | `/v1/users/{userId}/preferences` | Time zone, quiet hours, muted types and categories |
| `GET` | `/v1/web-push/public-key` | The app's VAPID public key (`applicationServerKey`) |
| `GET` | `/v1/users/{userId}/subscriptions` | Active devices of a user |
| `GET` | `/health` | Readiness probe |

```bash
curl -i -X POST http://localhost:8080/v1/notifications \
  -H "X-Api-Key: $API_KEY" \
  -H "Idempotency-Key: order-42-shipped" \
  -H "Content-Type: application/json" \
  -d '{
        "userId": "user-42",
        "type": "order.shipped",
        "title": "Your order is on its way",
        "body": "Driver arrives in about 20 minutes.",
        "url": "/orders/42",
        "tag": "order-42",
        "urgency": "high",
        "ttl": 1800
      }'
# HTTP/1.1 202 Accepted
# Location: /v1/notifications/0193...

curl -s http://localhost:8080/v1/notifications/0193... -H "X-Api-Key: $API_KEY"
```

```json
{
  "id": "0193...", "status": "dispatched", "deviceCount": 2,
  "summary": { "sent": 1, "failed": 1, "pending": 0 },
  "deliveries": [
    { "channel": "web_push", "status": "sent",     "attempts": 1, "providerStatus": 201 },
    { "channel": "web_push", "status": "failed",   "attempts": 1, "providerStatus": 410,
      "failureKind": "permanent", "error": "Subscription expired or was unsubscribed." },
    { "channel": "web_push", "status": "retrying", "attempts": 2, "providerStatus": 503,
      "failureKind": "transient", "error": "Push service error: Service Unavailable" }
  ]
}
```

| Field | Rules |
|---|---|
| `type` | Required. Lowercase, e.g. `order.shipped` |
| `title` | Required. ≤ 120 chars |
| `body` | ≤ 1000 chars |
| `url` | A relative path or an `https://` URL |
| `tag` | ≤ 32 URL-safe chars. Doubles as the Web Push **Topic**, so a newer message replaces a pending one |
| `data` | Flat map of scalars, ≤ 20 keys |
| `ttl` | Seconds, `0` to `2419200`. Default `86400`. Not sent after expiry |
| `urgency` | `very-low`, `low`, `normal` or `high` (RFC 8030) |
| `category` | `transactional` (default) or `bulk`: selects the delivery lane; bulk is frequency-capped |
| `sendAt` | ISO-8601 with offset, ≤ 30 days ahead. The TTL counts from here |
| Whole payload | ≤ 3 KB, so it fits the 4 KB Web Push limit after encryption |

### Preferences

```bash
curl -X PUT http://localhost:8080/v1/users/user-42/preferences -H "X-Api-Key: $API_KEY" \
  -H "Content-Type: application/json" -d '{
    "timezone": "Europe/Berlin",
    "quietHours": { "start": "22:00", "end": "07:00" },
    "mutedTypes": ["promo.weekly"],
    "mutedCategories": ["bulk"]
  }'
```

During quiet hours, notifications are **deferred** until the window ends. `urgency: high` goes
through. Muted ones are **suppressed**. Both show up in `GET /v1/notifications/{id}` as
`status`, `deferredUntil` and `suppressionReason`.

### Signed requests

Apps created with `make client-app name=acme args=--require-signing` must sign every request:

```
X-Signature-Timestamp: <unix seconds>
X-Signature: v1=<hex HMAC-SHA256(signingSecret, timestamp + "\n" + METHOD + "\n" + /path?query + "\n" + hex(SHA256(body)))>
```

The timestamp must be within ±5 minutes, and each signature is accepted once. Every `/v1` response
carries `X-RateLimit-Limit`, `X-RateLimit-Remaining` and `X-RateLimit-Reset`.

## Quality gates

```bash
make test-db   # once: create + migrate the test database
make qa        # php-cs-fixer, PHPStan (level max), Deptrac, PHPUnit
```

- **Unit tests** cover the domain rules and every use case, using in-memory adapters.
- **Functional tests** boot the real kernel against PostgreSQL. In the test environment the
  transports are `sync://` and the push service is a fake, so one HTTP request runs the whole
  pipeline: intake → outbox → fan-out → send → record. The fake push service returns 201, 410, 503
  or a timeout based on the endpoint, which exercises every outcome path. Google (OAuth2 and FCM)
  is faked through HttpClient's `mock_response_factory`; no test ever leaves the machine.
- CI runs every check on each push and reports all failures at once. `make hooks` runs the same
  checks locally before `git push`.

## Observability

```bash
make observability     # Prometheus :9090, Grafana :3000 (dashboard "Dispatch Notify", anonymous view)
```

`/metrics` exposes everything in Prometheus format to internal networks only (`METRICS_ALLOWED_IPS`).
The main scaling signal is **"Waiting in deliveries queues"**: if it keeps growing, add delivery
workers (`make scale n=…`).

## Load test

Seed 1M users and 1.5M devices, switch to the simulated push service, and drive the API with k6.
The full procedure, what to watch, and a results template are in **[docs/load-testing.md](docs/load-testing.md)**.

```bash
make loadtest-seed app=<client-app-id>
make loadtest key=<api-key> rate=1700 duration=10m   # ≈ 2,500 deliveries/s
```

**Results:** not published yet. Numbers will be added to [docs/load-testing.md](docs/load-testing.md#4-record)
together with the hardware they ran on; a figure without its environment is not a claim worth making.

## Operations

| Command | Purpose |
|---|---|
| `make logs-workers` | Follow `worker-outbox` and `worker-deliveries` |
| `make scale n=4` | Run 4 delivery workers |
| `make recover` | Recover stuck deliveries now (also runs every minute) |
| `make partitions` | Preview delivery-log partition changes (applied daily at 03:15) |
| `make fcm app=<id> key=var/fcm-key.json` | Attach a Firebase service account to a client app (stored encrypted; `var/` is git-ignored) |
| `make failed` / `make failed-retry` | Inspect / replay the dead-letter queue (handler errors only) |
| http://localhost:15672 | RabbitMQ management UI (login `app` / `app`) |

## Channels

| Channel | `channel` | `endpoint` holds | Credentials |
|---|---|---|---|
| Web Push (browsers) | `web_push` | push service URL, plus `keys.p256dh` / `keys.auth` | per-app VAPID keys, generated on app creation |
| FCM (Android, iOS via Firebase) | `fcm` | FCM registration token | per-app service account: `php bin/console app:client-app:configure-fcm <app-id> key.json` |

Register an Android device the same way as a browser:

```bash
curl -X POST http://localhost:8080/v1/subscriptions -H "X-Api-Key: $API_KEY" -H 'Content-Type: application/json' \
  -d '{"userId":"user-42","channel":"fcm","endpoint":"<FCM registration token>"}'
```

### Adding a channel

1. Add the case to `Subscription/Domain/Channel` and an address value object (validation only).
2. Implement `Delivery/Domain/Channel/ChannelSender` in `Delivery/Infrastructure/Channel/<Name>/`:
   map `PushMessage` to the provider request and every provider answer to a `SendResult`
   (`sent`, `transientFailure`, `permanentFailure`, `deviceGone`). Send batches concurrently.
3. If it needs per-tenant credentials, add a Shared contract and implement it in ClientApp.

Retries, idempotency, dead-token cleanup, preferences and metrics come for free. `FcmSender`
is the worked example.

## Known limits

Deliberate scope choices, not oversights:

- **Throughput is designed, not yet measured at scale.** The capacity model and load-test kit are
  in place; published numbers will follow a recorded run.
- **No APNs-direct channel.** iOS is reached through FCM. APNs would be a third `ChannelSender`.
- **Provider quotas are not modelled.** Large FCM broadcasts may need provider-side quota increases
  or spreading over time.
- **Single region, single PostgreSQL primary.** Read replicas and multi-region are out of scope.
- **No admin UI.** Client apps and credentials are managed with console commands.

## Roadmap

- [x] **v0.1**: skeleton, Docker, CI, tenants + API keys, subscription API, demo PWA
- [x] **v0.2**: notification intake (`Idempotency-Key`), transactional outbox, RabbitMQ, fan-out, Web Push sender
- [x] **v0.3**: result-based retries with backoff + jitter, DLQ, dead-token cleanup, crash recovery, transactional vs bulk lanes, partitioned delivery log
- [x] **v0.4**: user preferences, quiet hours, rate limits (Redis), scheduling and cancel, frequency caps, HMAC request signing, per-app VAPID keys
- [x] **v0.5**: concurrent sending (batch handler), Prometheus metrics, Grafana dashboard, k6 load test against 1.5M seeded devices
- [x] **v1.0**: FCM sender (proves channel extensibility), final docs

## Design decisions

1. [Modular monolith with hexagonal modules](docs/adr/0001-modular-monolith-hexagonal.md)
2. [Subscriptions are upserted by address fingerprint](docs/adr/0002-subscription-upsert-by-fingerprint.md)
3. [API keys: random, hashed, shown once](docs/adr/0003-api-key-authentication.md)
4. [Transactional outbox on PostgreSQL, idempotent consumers on RabbitMQ](docs/adr/0004-outbox-and-idempotent-consumers.md)
5. [Web Push via minishlink/web-push behind a channel port](docs/adr/0005-web-push-adapter.md)
6. [Result-based retries, a recovery job, and dead-token cleanup](docs/adr/0006-retries-recovery-and-token-hygiene.md)
7. [Delivery log partitioned monthly on UUIDv7 notification IDs](docs/adr/0007-partitioned-delivery-log.md)
8. [Recipient preferences, scheduling and frequency caps are decided at fan-out](docs/adr/0008-preferences-scheduling-and-frequency-caps.md)
9. [Tenant security: request signing, per-app VAPID keys, encryption at rest, rate limits](docs/adr/0009-tenant-security.md)
10. [Batched concurrent sending, Prometheus metrics, and a reproducible load test](docs/adr/0010-throughput-and-observability.md)
11. [FCM as the second channel, with no core changes](docs/adr/0011-fcm-channel.md)

Ideas after v1.0: APNs-direct channel, per-tenant delivery webhooks, admin UI, published load-test results.

## Contributing

Branch naming, commit style and the release process are in [CONTRIBUTING.md](CONTRIBUTING.md).

## License

MIT
