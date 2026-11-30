# ADR-0004: Transactional outbox on PostgreSQL, idempotent consumers on RabbitMQ

- Status: Accepted
- Date: 2026-11-24

## Context

Accepting a notification and queuing its delivery must be atomic. If the notification is stored
but the job is lost, the user never gets it. If the job is queued but the insert rolls back, a
notification is sent that does not exist. Writing to PostgreSQL and RabbitMQ cannot be one
transaction.

Volumes at 1M users differ by stage. Intake produces about 20 fan-out jobs per second on average
and about 200/s at peak. Fan-out multiplies that by the number of devices, which is up to
2,500 deliveries per second during broadcasts.

## Decision

1. **Outbox = Symfony Messenger's Doctrine transport** (`fanout` queue in `messenger_messages`).
   `SendNotificationHandler` runs inside the command bus transaction. Dispatching
   `FanOutNotification` inserts a row in the *same* transaction, so we get a transactional outbox
   without a custom relay table. LISTEN/NOTIFY wakes workers immediately.
2. **Deliveries go to RabbitMQ** (`deliveries` exchange). This queue carries high volume, needs
   per-message acknowledgement and scales horizontally with competing consumers.
3. **At-least-once everywhere, made safe by idempotent consumers:**
   - Fan-out is a no-op once the notification is `dispatched`.
   - Delivery claims a row that is unique on `(notification_id, subscription_id)` before calling the
     provider. A duplicate message finds the claim and stops.
4. **No provider call inside a DB transaction.** The Delivery handler uses two short
   transactions (claim, then record) with the HTTP call between them.

## Consequences

- The fan-out worker publishes to RabbitMQ before its own commit. If it crashes in between, the
  outbox redelivers the job and the duplicates are absorbed by the delivery claim. This is
  correct, but it adds a few extra messages in rare cases.
- A delivery worker that dies between claim and record leaves the row in `sending`. In v0.3 a
  reaper re-queues stale claims, and result-based retries with backoff handle `transient` failures.
- The Doctrine transport puts polling load on PostgreSQL. At about 200 jobs/s this is negligible.
  If intake grows by orders of magnitude, the fan-out queue can move to RabbitMQ behind a dedicated
  outbox relay without changing application code (only `messenger.yaml`).

## Alternatives considered

- **Publishing to RabbitMQ directly from the HTTP request**: rejected, because a lost message or a
  phantom notification is possible on any crash.
- **Debezium / CDC**: rejected for now. It is robust but needs Kafka Connect, which is heavy
  infrastructure for this volume.
- **Messenger 8.2's built-in outbox transport**: interesting, but the project stays on Symfony 7.4 LTS.
