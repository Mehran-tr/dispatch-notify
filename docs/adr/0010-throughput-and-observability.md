# ADR-0010: Batched concurrent sending, Prometheus metrics, and a reproducible load test

- Status: Accepted
- Date: 2026-12-02

## Context

The capacity model needs ~2,500 deliveries/s during a broadcast. Until v0.4, a delivery worker
made one provider request per message and waited for it. At ~80 ms per round-trip, that is about
12 deliveries/s per worker, so a broadcast would need ~200 workers. The claim "designed for 1M users"
was also unmeasured: there were no metrics and no load test.

## Decision

**1. Batch the queue, send concurrently.** `DeliverToDeviceBatchHandler` is a Messenger
`BatchHandlerInterface` adapter. It collects up to `DELIVERY_BATCH_SIZE` (50) un-acked messages
and hands them to the application service `DeliverToDeviceHandler::deliverAll()`, which:
- claims each delivery (idempotency unchanged);
- groups the messages by channel and calls `ChannelSender::sendBatch()`. The Web Push adapter
  queues them in minishlink and flushes with 50 requests in flight (Guzzle pool), one library
  client per tenant VAPID key;
- records each outcome in its own short transaction, then acks the batch.

A worker therefore pays one round-trip per *batch*, which in theory gives ~50× per-worker
throughput. An idle worker flushes a partial batch immediately, so low traffic adds no latency.
The framework-specific batching stays in Infrastructure; the Application service is a plain
method that takes a list.

**2. Metrics through a port.** `Metrics` (increment/observe) in Shared/Application, with a
Prometheus adapter backed by **Redis** storage. API nodes and workers write into one registry, so
a single `/metrics` scrape sees the whole system. Metrics are best-effort and never throw into
business code (except for programming errors such as an unknown metric name).

| Signal | Metric |
|---|---|
| Throughput | `dispatch_notifications_accepted_total`, `dispatch_deliveries_total{outcome}` |
| Saturation | `dispatch_queue_messages{transport}`, read from the transports at scrape time |
| Latency | `dispatch_provider_batch_seconds`, `dispatch_dispatch_lag_seconds`, `dispatch_http_request_seconds{route}` |
| Errors / hygiene | outcomes `failed_*`, `dispatch_devices_expired_total`, `dispatch_deliveries_recovered_total`, DLQ depth |

HTTP metrics are labelled by route **name**, never raw path, so label cardinality stays bounded.
`/metrics` is unauthenticated, so it answers only to `METRICS_ALLOWED_IPS`.

**3. Measure our system, not Google's.** For load tests, `WEB_PUSH_GATEWAY=simulated` replaces the
push services with a simulator: a configurable latency (one batch lasts as long as its slowest
request), a 0.5 % "gone" rate and a 1 % transient-error rate. A seeder inserts 1M users and 1.5M
devices with `generate_series` in about a minute. k6 drives `POST /v1/notifications` at a fixed
arrival rate. Prometheus and Grafana (Compose profile `observability`) show where the system bends.

## Consequences

- A batch shares one failure domain. If the DB is down mid-batch, the whole batch is nacked and
  retried, and deliveries already recorded are skipped by the idempotency check.
- Concurrency (50) and batch size (50) are tuning knobs. The defaults are conservative; the load
  test is the tool for tuning them.
- The load test does not measure push-provider throttling (e.g. FCM project quotas). That is an
  external limit to plan for with the provider, not something a local test can show.
- Results depend on the machine. `docs/load-testing.md` asks for hardware and configuration to be
  recorded next to every result, and the README only quotes measured numbers.
