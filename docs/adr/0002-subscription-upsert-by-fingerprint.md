# ADR-0002: Subscriptions are upserted by address fingerprint

- Status: Accepted
- Date: 2026-11-23

## Context

A device's identity is its push address (Web Push endpoint or FCM token), not our ID. Clients
re-send their subscription on every app start (recommended practice, because browsers rotate
subscriptions), devices change owners (shared tablets, logout and login), and encryption keys can
rotate. Endpoints can be around 1 KB long.

## Decision

- Registration is an **upsert keyed by `(client_app_id, sha256(channel | address))`**, with a unique
  constraint on those two columns.
- Re-registering **renews** the row: it reactivates it, refreshes credentials and `last_seen_at`, and
  reassigns it to the current user.
- `201 Created` is returned for a new subscription and `200 OK` for a renewal.
- Each user may have at most **20 active devices**. Beyond that, the least recently seen device is
  revoked, which bounds fan-out cost per user.
- A concurrent duplicate insert surfaces as `409 Conflict`. It is safe for the client to retry.

## Consequences

- No duplicate deliveries to the same browser, which is the most common real-world push bug.
- A fixed-length unique index, independent of endpoint length.
- Fan-out reads use a partial index `WHERE status = 'active'`, so revoked rows don't slow it down.
