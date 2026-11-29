# Dispatch Notify

A multi-tenant **push notification service** built with Symfony. Client applications call one API to
notify a user; the service handles devices, fan-out, delivery, and per-device outcomes.

Designed for **1M users** (≈1.5M devices), built as a **modular monolith** with **hexagonal
architecture** inside each module, and with architecture rules enforced in CI.

> Status: **v0.2**. Notification intake with `Idempotency-Key`, transactional outbox, RabbitMQ,
> fan-out workers, and real Web Push delivery. See the [roadmap](#roadmap).

---

## Architecture

```mermaid
flowchart LR
    CA[Client app backend] -- "POST /v1/notifications<br/>X-Api-Key, Idempotency-Key" --> API[HTTP API]
    API -- "1 transaction" --> DB[(PostgreSQL<br/>notifications + outbox)]
    DB -- "LISTEN/NOTIFY" --> FO[worker-fanout]
    FO -- "1 msg per device" --> MQ{{RabbitMQ<br/>deliveries}}
    MQ --> DW[worker-deliveries ×N]
    DW -- "claim → send → record" --> DB
    DW -- "VAPID + aes128gcm" --> PS[Push services<br/>FCM / Mozilla / Apple]
    PS --> B[Browser service worker]
```

**Why it is built this way**

| Concern | Design |
|---|---|
| A crash should lose nothing and create no phantom notifications | **Transactional outbox**: the fan-out job is inserted in the same DB transaction as the notification ([ADR-0004](docs/adr/0004-outbox-and-idempotent-consumers.md)) |
| Client retries must not double-send | `Idempotency-Key` header; a replay returns the original `202` with `Idempotent-Replayed: true`, and the same key with a different body returns `422` |
| Queue redelivery must not double-send | **Idempotent consumers**: fan-out is a no-op once dispatched, and each delivery claims a row unique on `(notification, device)` |
| A slow push service must not exhaust DB connections | The provider HTTP call runs *between* two short transactions, never inside one |
| "Device gone" vs "provider down" need different handling | `SendResult` is `sent`, `permanent` or `transient` ([ADR-0005](docs/adr/0005-web-push-adapter.md)) |
| Adding FCM or APNs later | Implement `ChannelSender`. The adapter is auto-registered and no core code changes |
| Throughput scales with load | Stateless API plus `worker-deliveries` scaled horizontally (`make scale n=8`) |

### Modules

| Module | Owns | Talks to others via |
|---|---|---|
| `ClientApp` | Tenants, API keys, authentication | — |
| `Subscription` | Devices / push addresses per user | publishes `DeviceDirectory` |
| `Notification` | Intake, idempotency, fan-out | uses `DeviceDirectory`, `DeliveryStatusReader`; emits `DeliverToDevice` |
| `Delivery` | Per-device sending and outcomes, channel adapters | publishes `DeliveryStatusReader`; consumes `DeliverToDevice` |
| `Shared` | IDs, bus/transaction ports, **published contracts**, error handling | — |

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
| Delivery rows | ~80M/month → monthly partitions + 90-day retention (v0.3) |

## Getting started

Requirements: Docker + Docker Compose, `make`.

```bash
make up                         # API :8080, workers, PostgreSQL, RabbitMQ (:15672), demo client :5173
make client-app name=demo       # prints the API key once
make vapid                      # prints a VAPID key pair
```

1. Put **both** VAPID keys into `.env.local` (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, plus a real
   `VAPID_SUBJECT`), then run `docker compose restart worker-deliveries`.
2. `cp client/.env.example client/.env.local`, paste the API key and the VAPID **public** key, then run
   `docker compose restart client`.
3. Open http://localhost:5173, click **Enable notifications**, then **Send test push**.

## API

All `/v1` endpoints require `X-Api-Key`. Errors use [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457)
`application/problem+json`.

| Method | Path | Description |
|---|---|---|
| `POST` | `/v1/notifications` | Notify a user on all their devices. Returns `202` with a `Location` header |
| `GET` | `/v1/notifications/{id}` | Status, summary and per-device delivery outcomes |
| `POST` | `/v1/subscriptions` | Register or renew a device. Returns `201` if new, `200` if renewed |
| `DELETE` | `/v1/subscriptions/{id}` | Revoke a device. Returns `204` |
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
    { "channel": "web_push", "status": "sent",   "providerStatus": 201, "failureKind": null },
    { "channel": "web_push", "status": "failed", "providerStatus": 410, "failureKind": "permanent",
      "error": "Subscription expired or was unsubscribed." }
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
| Whole payload | ≤ 3 KB, so it fits the 4 KB Web Push limit after encryption |

## Quality gates

```bash
make test-db   # once: create + migrate the test database
make qa        # php-cs-fixer, PHPStan (level max), Deptrac, PHPUnit
```

- **Unit tests** cover the domain rules and every use case, using in-memory adapters.
- **Functional tests** boot the real kernel against PostgreSQL. In the test environment the
  transports are `sync://` and the push service is a fake, so one HTTP request runs the whole
  pipeline: intake → outbox → fan-out → send → record. The fake push service returns 201, 410, 503
  or a timeout based on the endpoint, which exercises every outcome path.

## Operations

| Command | Purpose |
|---|---|
| `make logs-workers` | Follow the fan-out and delivery workers |
| `make scale n=4` | Run 4 delivery workers |
| `make failed` | Inspect messages that exhausted their handler retries |
| http://localhost:15672 | RabbitMQ management UI (login `app` / `app`) |

## Roadmap

- [x] **v0.1**: skeleton, Docker, CI, tenants + API keys, subscription API, demo PWA
- [x] **v0.2**: notification intake (`Idempotency-Key`), transactional outbox, RabbitMQ, fan-out, Web Push sender
- [ ] **v0.3**: result-based retries with backoff + jitter, DLQ, dead-token cleanup (404/410 deactivate the device), stale-claim reaper, transactional vs bulk queues, partitioned delivery log
- [ ] **v0.4**: user preferences, quiet hours, rate limits (Redis), scheduling, HMAC request signing, per-app VAPID keys
- [ ] **v0.5**: concurrent sending (batch handler), Prometheus metrics, Grafana dashboard, k6 load test against 1.5M seeded devices
- [ ] **v1.0**: FCM sender (proves channel extensibility), final docs

## Design decisions

1. [Modular monolith with hexagonal modules](docs/adr/0001-modular-monolith-hexagonal.md)
2. [Subscriptions are upserted by address fingerprint](docs/adr/0002-subscription-upsert-by-fingerprint.md)
3. [API keys: random, hashed, shown once](docs/adr/0003-api-key-authentication.md)
4. [Transactional outbox on PostgreSQL, idempotent consumers on RabbitMQ](docs/adr/0004-outbox-and-idempotent-consumers.md)
5. [Web Push via minishlink/web-push behind a channel port](docs/adr/0005-web-push-adapter.md)

## License

MIT
