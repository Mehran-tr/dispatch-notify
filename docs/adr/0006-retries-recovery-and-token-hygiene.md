# ADR-0006: Result-based retries, a recovery job, and dead-token cleanup

- Status: Accepted
- Date: 2026-11-29

## Context

v0.2 recorded transient provider failures (429, 5xx, timeouts) but never retried them. A worker
that died mid-send left its delivery in `sending` forever. Devices that push services reported as
gone (404/410) kept receiving fan-out, costing a provider call each time. At 1M users this is
not a corner case: browsers drop subscriptions constantly, and a provider hiccup fails thousands
of deliveries at once.

## Decision

**1. Retries are a domain decision, not a transport feature.** Messenger's transport retries only
cover *handler exceptions* (DB down, bugs). Provider outcomes are recorded on the `Delivery`, and
`Delivery::record()` decides the next step using `RetryPolicy`:

- Exponential backoff with **full jitter**: the delay is uniform in `[0, min(600s, 2s · 2^(n-1)))`,
  so a burst of failures doesn't come back as a synchronized retry wave.
- **Retry-After** (429/503) is a lower bound.
- The budget is 5 attempts (configurable). No retry is scheduled past the notification's TTL.
- The retry is a delayed `DeliverToDevice` carrying `attempt = n+1`. RabbitMQ delay queues hold it.

**2. The attempt number makes retries safe against duplicates.** `Delivery::beginAttempt(n)` only
succeeds for exactly the next scheduled attempt of a `retrying` delivery. Stale duplicates, early
redeliveries and reaper re-sends of an attempt that is already running are dropped.

**3. Publish ordering.** The retry message is published *after* the result is committed, so a fast
consumer never sees the pre-commit state. The gap this leaves (a crash between commit and
publish) is closed by:

**4. A recovery job** (`app:deliveries:recover`, every minute via Symfony Scheduler). `due_at` is
either the lease of an in-flight attempt (5 min) or the time of the next retry:

- `sending` past its lease: the worker died. This counts as a transient failure and goes through
  the normal policy and budget.
- `retrying` overdue by more than 60 s: the retry message was lost, so it is re-published once
  (`deferRecovery`).
- The rebuilt message comes from the Notification module via the `NotificationRenderer` contract.
  The 3 KB payload is not duplicated onto 80M delivery rows per month.

**5. Dead-token cleanup through an integration event.** 404/410 produces
`SendResult::deviceGone()`. In the *same* transaction as the result, Delivery publishes
`DeviceUnreachable` to the `events` outbox (PostgreSQL), and the Subscription module expires the
device. Re-registering the same endpoint reactivates it. A revoked device stays revoked.

**6. Dead-letter queue = Messenger's `failed` transport.** It holds messages whose handler kept
throwing. Inspect it with `make failed` and replay it with `make failed-retry` once the cause is fixed.

## Consequences

- Between "sending" and "recorded" there is a window where a slow but alive worker and a reaper
  retry could both send. The 5-minute lease against a 10-second HTTP timeout makes this rare, and
  the Web Push `Topic` header collapses such duplicates on the device.
- Delivery is an explicit state machine (`sending → retrying → sending → … → sent|failed`) with
  unit tests for each transition. This is more code than "let the queue retry", but every outcome
  is visible in `GET /v1/notifications/{id}`.
