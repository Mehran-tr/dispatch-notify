# ADR-0007: Delivery log partitioned monthly on UUIDv7 notification IDs

- Status: Accepted
- Date: 2026-11-29

## Context

`deliveries` is the biggest table: about 2.5M rows per day and about 80M per month at 1M users.
Deleting old rows at that rate creates heavy VACUUM load and table bloat. Monthly partitions turn
retention into an instant `DROP TABLE`.

The obvious partition key, `created_at`, conflicts with our idempotency key. PostgreSQL requires
every unique index on a partitioned table to include the partition key, and
`UNIQUE (notification_id, subscription_id)` does not contain `created_at`. Adding it would make
the constraint useless, because a duplicate message gets a different `created_at`.

## Decision

- **Partition by `RANGE (notification_id)`.** Notification IDs are **UUIDv7**, whose first 48 bits
  are a millisecond timestamp, so the UUID order is the time order. The boundary for a month is the
  smallest v7 UUID of that instant (`DeliveryPartitions::uuidV7LowerBound()`). Every UUID generated
  during the month falls inside the partition, and a unit test proves it.
- The idempotency index `(notification_id, subscription_id)` now contains the partition key, so it
  stays enforceable. The hot-path lookup (claim, `GET /v1/notifications/{id}`) is pruned to one
  partition.
- The primary key is `(notification_id, id)`. Doctrine still addresses rows by `id`, which
  `idx_deliveries_id` serves: one probe per partition, about 4 partitions with 90-day retention.
- The recovery job uses a partial index, `due_at WHERE status IN ('sending', 'retrying')`, which
  stays tiny because almost all rows are final.
- `app:deliveries:partitions` runs daily. It keeps 3 months of partitions ready ahead and drops
  months that ended more than 90 days ago. A `DEFAULT` partition catches anything out of range and
  should stay empty.
- The physical schema belongs to the migrations. `schema_filter` keeps `deliveries*` out of
  Doctrine schema diffs.

## Consequences

- Deliveries are grouped by the notification's month, not the attempt's. A notification sent on
  the 31st that retries into the 1st stays in the old partition, which is what retention wants.
- After 90 days, `GET /v1/notifications/{id}` shows a notification without per-device outcomes.
- `notifications` (about 45M rows per month) can use the same scheme later. It isn't needed yet,
  because nothing in the hot path scans it.
