# ADR-0005: Web Push via minishlink/web-push behind a channel port

- Status: Accepted
- Date: 2026-11-24

## Context

Web Push needs RFC 8291 payload encryption, RFC 8292 VAPID JWT signing and RFC 8030 headers
(TTL, Urgency, Topic). Implementing the cryptography ourselves is risky and adds nothing. We also
need to tell "device gone" apart from "provider down", and Symfony Notifier hides the provider's
status codes.

## Decision

- **`ChannelSender` port** in the Delivery domain. It returns a `SendResult`: `sent`,
  `permanentFailure` or `transientFailure`. Adapters are auto-registered through a service tag.
- **`WebPushSender`** owns the business mapping from status code to outcome:

  | Response | Outcome |
  |---|---|
  | 2xx | sent |
  | 404, 410 | permanent (subscription gone; v0.3 also deactivates it) |
  | 400, 401, 403, 413 | permanent (fix the request or configuration) |
  | 429, 5xx, no response | transient (retried from v0.3) |

- **`WebPushGateway`** is a thin seam around `minishlink/web-push` that does the protocol work
  only. Tests replace it with `FakeWebPushGateway`, so the full pipeline runs in CI without network
  access.
- **One VAPID key pair per deployment** for now (`VAPID_*` env vars). Per-client-app keys, stored
  encrypted on `ClientApp`, come later. Each tenant will then subscribe with its own public key.
- The aes128gcm content encoding is the RFC 8291 standard, supported by all current browsers.
- The plaintext payload is capped at 3 KB, safely under the 4 KB encrypted limit, and the cap is
  validated at intake. The tag doubles as the Web Push `Topic` (collapse key), so its format is
  restricted to ≤32 URL-safe characters.

## Consequences

- Adding FCM or APNs means writing one new adapter class. Nothing else changes.
- v0.2 sends one request per message. Concurrent sending (Messenger `BatchHandlerInterface` plus
  the library's batched flush) is a v0.5 throughput task, and the k6 load test will measure it.
