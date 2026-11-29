# ADR-0001: Modular monolith with hexagonal modules

- Status: Accepted
- Date: 2026-11-23

## Context

The service must handle ~1M users and ~1.5M devices, with bursts of ~2,500 deliveries/s during
broadcasts. A small team will maintain it, and channels (Web Push, FCM, APNs, email) must be
addable without touching core logic.

## Decision

- **One deployable, several processes.** The same codebase runs as an HTTP API and (from v0.2) as
  Messenger workers per queue. Each process type scales independently.
- **Modules with hard boundaries** (`ClientApp`, `Subscription`, later `Notification` and `Delivery`).
  Modules only depend on `Shared`, and each module owns its tables. There are no cross-module
  foreign keys.
- **Hexagonal layering inside each module.** The domain has no framework dependencies; ports are
  interfaces in the Domain/Application layers, and adapters live in Infrastructure.
- **Boundaries are enforced by Deptrac in CI**, not by code review alone.
- Doctrine mapping is in **XML**, so domain classes carry no persistence attributes.
- `symfony/uid` is the single library allowed in the domain (for UUIDv7 generation).

## Consequences

- Microservice-level separation without network calls, distributed transactions or operational
  overhead. At this scale those costs would buy nothing.
- A module can later be extracted into its own service, because its data and dependencies are
  already isolated.
- More files per feature than a CRUD controller. This is accepted for clarity and testability.

## Alternatives considered

- **Microservices**: rejected at this scale. The operational cost is high and the throughput need is modest.
- **Kafka instead of RabbitMQ**: rejected. Per-message routing, delays and DLQs matter more here than log retention and replay.
