# Load testing

Goal: check the capacity model against measurements on known hardware:

| Target | Requests | Deliveries |
|---|---|---|
| Transactional peak | 200 notifications/s | ~300/s |
| Broadcast (1.5M devices in 10 min) | ~1,700 notifications/s | ~2,500/s |

The push services are **simulated** (`WEB_PUSH_GATEWAY=simulated`), so the test measures this
system (API, outbox, RabbitMQ, workers, PostgreSQL, Redis) and never sends real pushes.
See [ADR-0010](adr/0010-throughput-and-observability.md).

## 1. Prepare

```bash
# .env.local: load-test settings (remove afterwards!)
WEB_PUSH_GATEWAY=simulated
SIMULATED_PUSH_LATENCY_MS=80
API_RATE_LIMIT_PER_MINUTE=10000000     # the test client is one tenant
APP_ENV=prod                           # dev mode (profiler, debug) distorts results

make up && make observability          # Grafana: http://localhost:3000 → "Dispatch Notify"
make client-app name=loadtest          # note the ID and API key
make loadtest-seed app=<client-app-id> # 1M users, 1.5M devices (~1 min)
make scale n=4                         # delivery workers
```

## 2. Run

```bash
# Transactional peak, 5 minutes
make loadtest key=<api-key> rate=200 duration=5m

# Broadcast-level delivery rate
make loadtest key=<api-key> rate=1700 duration=10m

# Find the knee: ramps to 2x the rate
LOADTEST_SCENARIO=ramp make loadtest key=<api-key> rate=1000
```

k6 fails the run when API p95 ≥ 150 ms, p99 ≥ 400 ms, or errors ≥ 1 %. The API only stores the
notification and writes the outbox row, so its latency must stay flat even while deliveries back up.

## 3. Read the results

| Question | Where |
|---|---|
| Is the API fast? | k6 summary (`http_req_duration`), dashboard "API latency p95" |
| Do workers keep up? | "Waiting in deliveries queues" must stay flat. If it grows, add workers or raise `DELIVERY_BATCH_SIZE` |
| Sustained delivery rate | Prometheus: `sum(rate(dispatch_deliveries_total{outcome!="skipped"}[1m]))` |
| End-to-end freshness | "Dispatch lag p95" |
| Is concurrency working? | "Average delivery batch size" should approach `DELIVERY_BATCH_SIZE` under load |

## 4. Record

Record every run with its environment. A number without its hardware means nothing.

| Date | Hardware | Workers × batch | Scenario | Notifications/s | Deliveries/s (sustained) | API p95 | Queue stable? | Notes |
|---|---|---|---|---|---|---|---|---|
| | | | | | | | | |

## Known limits of this test

- **Provider throttling is not simulated.** FCM, for example, has per-project quotas. At broadcast
  scale, coordinate with the provider or spread the send.
- **Single host.** API, workers and databases share one machine and compete for CPU, so
  production with separate nodes should do better. Treat local numbers as a floor.
- Seeded devices go to one tenant. Multi-tenant fairness (separate VAPID clients, rate limits) is
  covered by tests, not by this load test.
