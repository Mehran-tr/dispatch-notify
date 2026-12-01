# ADR-0008: Recipient preferences, scheduling and frequency caps are decided at fan-out

- Status: Accepted
- Date: 2026-11-30

## Context

Client apps want to schedule notifications ("remind at 09:00"). Users want to mute categories
and not be woken at night. Nobody wants a campaign sent five times a day. Each rule can say
"not now", "not ever" or "later", and all of them depend on the time at which the notification
would actually go out.

## Decision

- **One decision point: the fan-out job.** Intake only validates and stores. The fan-out handler
  asks, in order:
  1. Is it due yet (`sendAt`, `deferredUntil`)? If not, it re-queues itself for the remaining time.
  2. Has it expired? Then it is **suppressed**.
  3. What do the recipient's preferences say (`RecipientPreferences` contract)? Mute rules lead to
     **suppress**. Quiet hours lead to **defer** until the window ends, or suppress if it would
     expire first.
  4. Is it bulk, and is the user's daily bulk allowance used up? Then **suppress**.
  5. Otherwise, one delivery per device.

  Because the rules run when the notification is due, they use the user's *current* preferences.
  A user who unmutes at 08:59 gets the 09:00 notification.

- **Delays live in the outbox.** Scheduled and deferred jobs are Doctrine-transport messages with
  `available_at` in the future, written in the same transaction as the status change. No cron
  scans the notifications table.

- **Cancel without hunting queues.** `DELETE /v1/notifications/{id}` flips the status. The pending
  job wakes up, sees `cancelled` and stops. A notification that was already dispatched returns `409`.

- **Quiet hours are evaluated in the user's IANA time zone** (DST-correct). `urgency: high` (OTPs,
  "your driver is here") bypasses them by design. Muting always wins.

- **Frequency cap** is a fixed window in Redis (`bulk_per_user`, default 3 per day), shared by all
  workers. Transactional notifications are never capped.

- **Preferences are their own module.** Notification depends only on the `RecipientPreferences`
  contract, so the preference store could move (to a CDP, for example) without touching fan-out.

## Consequences

- `GET /v1/notifications/{id}` explains every non-delivery (`suppressionReason`, `deferredUntil`).
- A user's quiet hours can push delivery by up to a day. The TTL check keeps stale messages from
  arriving after they stopped mattering.
- The cap is consumed inside the fan-out transaction. If that transaction rolls back, one unit of
  the allowance is lost. That's acceptable for an anti-spam limit.
