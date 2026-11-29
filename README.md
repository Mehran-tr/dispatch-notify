# Dispatch Notify

A multi-tenant **push notification service** built with Symfony. Client applications call one API to
notify a user; the service handles devices, fan-out, retries, and token hygiene.

Designed for **1M users** (≈1.5M devices), built as a **modular monolith** with **hexagonal
architecture** inside each module, and with architecture rules enforced in CI.

> Status: **v0.1**. Tenants, API-key auth, and device subscription management (Web Push + FCM tokens).
> Sending lands in v0.2. See the [roadmap](#roadmap).

---

## Architecture

```mermaid
flowchart LR
    CA[Client apps] -- X-Api-Key --> API[HTTP API<br/>stateless]
    PWA[Browser / PWA] -. subscription via client app .-> CA
    API --> DB[(PostgreSQL)]
    API -. v0.2 .-> OB[Outbox relay] -.-> MQ{{RabbitMQ}}
    MQ -.-> FO[Fan-out workers] -.-> SND[Channel senders]
    SND -.-> P[Web Push / FCM / APNs]
```

Solid lines exist in v0.1; dotted lines are the planned delivery pipeline.

### Modules

| Module | Owns | Depends on |
|---|---|---|
| `ClientApp` | Tenants, API keys, authentication | `Shared` |
| `Subscription` | Devices and push addresses per user | `Shared` |
| `Shared` | IDs, bus ports, error handling, security principal | — |

Every module uses the same layering:

```
src/<Module>/
├── Domain/          entities, value objects, repository ports: no framework code
├── Application/     one folder per use case: Command/Query + Handler
├── Infrastructure/  Doctrine adapters, XML mappings, security
└── UI/              HTTP controllers, CLI commands (thin adapters)
```

Rules are enforced by **Deptrac**, not by convention:

- `deptrac.layers.yaml`: Domain → nothing (except `symfony/uid`), Application → Domain, and no Symfony or Doctrine code in either.
- `deptrac.modules.yaml`: modules may use `Shared`, never each other.

### Capacity model

| Assumption | Value |
|---|---|
| Users / devices | 1M / ~1.5M subscriptions |
| Transactional sends | ~1.5M/day ≈ 20/s avg, **~200/s peak** |
| Broadcast | 1.5M deliveries in 10 min ≈ **2,500/s** |
| Delivery log | ~80M rows/month → monthly partitions, 90-day retention (v0.3) |

The bottleneck is outbound HTTP to push providers, not the database. So workers send
concurrently and scale horizontally, and transactional and bulk traffic get separate queues.

### Design decisions

- [ADR-0001](docs/adr/0001-modular-monolith-hexagonal.md): Modular monolith with hexagonal modules
- [ADR-0002](docs/adr/0002-subscription-upsert-by-fingerprint.md): Subscriptions are upserted by address fingerprint
- [ADR-0003](docs/adr/0003-api-key-authentication.md): API keys: random, hashed, shown once

---

## Getting started

Requirements: Docker + Docker Compose, `make`.

```bash
make up                         # API on :8080, demo client on :5173 (installs deps, runs migrations)
make client-app name=demo       # prints the API key once
make vapid                      # prints a VAPID key pair
cp client/.env.example client/.env.local   # paste the API key and the VAPID *public* key
docker compose restart client
```

Open http://localhost:5173, click **Enable notifications**, then **Local test notification**.

## API

All `/v1` endpoints require `X-Api-Key`. Errors use [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) `application/problem+json`.

| Method | Path | Description |
|---|---|---|
| `POST` | `/v1/subscriptions` | Register or renew a device. Returns `201` if new, `200` if renewed |
| `DELETE` | `/v1/subscriptions/{id}` | Revoke a device. Returns `204`; idempotent |
| `GET` | `/v1/users/{userId}/subscriptions` | Active devices of a user |
| `GET` | `/health` | Readiness probe (no auth) |

```bash
curl -X POST http://localhost:8080/v1/subscriptions \
  -H "X-Api-Key: $API_KEY" -H 'Content-Type: application/json' \
  -d '{
        "userId": "user-42",
        "channel": "web_push",
        "endpoint": "https://fcm.googleapis.com/fcm/send/abc123",
        "keys": { "p256dh": "BNcR...DkM", "auth": "tBHI...CXg" }
      }'
```

Behaviour worth knowing:

- **Idempotent registration.** Clients may re-send on every app start. The same endpoint maps to the same subscription, which is reactivated and, on shared devices, moved to the new user.
- **Device cap.** A user can have up to 20 active devices. Registering a 21st evicts the least recently seen one.
- **Tenant isolation.** IDs from another client app return `404`, never `403`, so they leak no information.

## Quality gates

```bash
make test-db   # once: create + migrate the test database
make qa        # php-cs-fixer, PHPStan (level max), Deptrac, PHPUnit
```

| Tool | Purpose |
|---|---|
| PHPUnit | Unit tests (domain + use cases with in-memory adapters) and functional API tests on PostgreSQL |
| PHPStan | `level: max` with the Symfony, Doctrine and PHPUnit extensions |
| Deptrac | Layer and module boundaries |
| PHP CS Fixer | `@Symfony` + risky rules |

CI (`.github/workflows/ci.yml`) runs all of the above, builds the demo client, and builds the
production Docker image.

## Roadmap

- [x] **v0.1**: skeleton, Docker, CI, tenants + API keys, subscription API, demo PWA
- [ ] **v0.2**: notification intake (`Idempotency-Key`), transactional outbox, RabbitMQ, fan-out, Web Push sender
- [ ] **v0.3**: retries with backoff + jitter, DLQ, dead-token cleanup (404/410), transactional vs bulk queues, partitioned delivery log
- [ ] **v0.4**: user preferences, quiet hours, rate limits (Redis), scheduling, HMAC request signing
- [ ] **v0.5**: Prometheus metrics, Grafana dashboard, k6 load test against 1.5M seeded devices
- [ ] **v1.0**: FCM sender (proves channel extensibility), final docs

## License

MIT
