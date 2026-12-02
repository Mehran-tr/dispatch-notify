// k6 load test for POST /v1/notifications. See docs/load-testing.md.
//
// One request = one notification to a random seeded user ("lt-user-N", ~1.5 devices each),
// so the delivery rate the workers must sustain is about RATE x 1.5.
//   RATE=200  -> ~300 deliveries/s   (transactional peak in the capacity model)
//   RATE=1700 -> ~2,500 deliveries/s (the broadcast target: 1.5M devices in 10 minutes)
//
// Env: API_URL, API_KEY (required), RATE (req/s), DURATION, USERS, SCENARIO=steady|ramp
import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';

const API_URL = __ENV.API_URL || 'http://localhost:8080';
const API_KEY = __ENV.API_KEY;
const RATE = parseInt(__ENV.RATE || '200', 10);
const DURATION = __ENV.DURATION || '5m';
const USERS = parseInt(__ENV.USERS || '1000000', 10);
const SCENARIO = __ENV.SCENARIO || 'steady';

if (!API_KEY) {
  throw new Error('API_KEY is required (make loadtest key=...)');
}

const rejected = new Counter('notifications_rejected');

const scenarios = {
  steady: {
    executor: 'constant-arrival-rate',
    rate: RATE,
    timeUnit: '1s',
    duration: DURATION,
    preAllocatedVUs: Math.max(20, Math.ceil(RATE / 4)),
    maxVUs: Math.max(100, RATE * 2),
  },
  // Finds the knee: where p95 latency or the deliveries queue starts to run away.
  ramp: {
    executor: 'ramping-arrival-rate',
    startRate: Math.ceil(RATE / 10),
    timeUnit: '1s',
    preAllocatedVUs: Math.max(20, Math.ceil(RATE / 4)),
    maxVUs: Math.max(100, RATE * 3),
    stages: [
      { target: RATE, duration: '2m' },
      { target: RATE, duration: DURATION },
      { target: RATE * 2, duration: '2m' },
    ],
  },
};

export const options = {
  scenarios: { notifications: scenarios[SCENARIO] },
  thresholds: {
    // The API only stores + enqueues (outbox): it must stay fast regardless of delivery backlog.
    http_req_duration: ['p(95)<150', 'p(99)<400'],
    http_req_failed: ['rate<0.01'],
    // k6 could not keep the arrival rate: the client, not the system, is the bottleneck.
    dropped_iterations: ['count<10'],
  },
  summaryTrendStats: ['avg', 'p(50)', 'p(95)', 'p(99)', 'max'],
};

const ETA_MINUTES = [5, 10, 15, 20, 30];

export default function () {
  const user = Math.floor(Math.random() * USERS);
  const order = `${__VU}-${__ITER}`;

  const res = http.post(
    `${API_URL}/v1/notifications`,
    JSON.stringify({
      userId: `lt-user-${user}`,
      type: 'order.shipped',
      title: 'Your order is on its way',
      body: `Driver arrives in about ${ETA_MINUTES[__ITER % ETA_MINUTES.length]} minutes.`,
      url: `/orders/${order}`,
      tag: `order-${order}`.slice(0, 32),
      urgency: 'high',
      ttl: 1800,
    }),
    {
      headers: {
        'Content-Type': 'application/json',
        'X-Api-Key': API_KEY,
        'Idempotency-Key': `lt-${order}-${Date.now()}`,
      },
      tags: { name: 'POST /v1/notifications' },
    },
  );

  if (!check(res, { 'accepted (202)': (r) => r.status === 202 })) {
    rejected.add(1);
  }
}
