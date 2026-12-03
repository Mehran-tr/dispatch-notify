# ADR-0011: FCM as the second channel, with no core changes

- Status: Accepted
- Date: 2026-12-02

## Context

ADR-0005 put Web Push behind a `ChannelSender` port and claimed a new channel would need no
domain or application changes. Until now only one channel existed, so the claim was untested.
Android (and iOS apps built on Firebase) are reached through Firebase Cloud Messaging.

## Decision

**1. One adapter, auto-registered.** `FcmSender` implements `ChannelSender` and is picked up by
the `app.channel_sender` tag. Fan-out, idempotency, retries, the batch handler, dead-token
cleanup and metrics (`channel` label) are reused as they are. Subscriptions already accepted
`channel: fcm` with the registration token in `endpoint`.

**2. FCM HTTP v1 over Symfony HttpClient, no Google SDK.** The legacy API is shut down; v1 needs
an OAuth2 access token from a service account. `GoogleServiceAccountJwt` signs the RS256
assertion with `openssl_sign` and `FcmAccessTokens` exchanges it and caches the token per service
account for the life of the worker (refreshed 60 s before expiry, or on a 401). The SDK would add
a large dependency tree for two HTTP calls.

**3. Concurrency without a pool library.** `sendBatch()` starts every request before reading
any response; HttpClient multiplexes them (HTTP/2 to `fcm.googleapis.com`). Same one-round-trip-
per-batch property as the Web Push adapter (ADR-0010).

**4. Error model mapped to our three outcomes.** FCM's precise reason is in
`error.details[].errorCode`, not the HTTP status:

| FCM | Outcome |
|---|---|
| `UNREGISTERED` / 404, `INVALID_ARGUMENT` about the token | device gone → `DeviceUnreachable`, subscription expired |
| `QUOTA_EXCEEDED` / 429, `UNAVAILABLE`, `INTERNAL`, 5xx, timeouts | transient, honours `Retry-After` |
| 401 (expired access token) | transient, token dropped and re-fetched |
| `SENDER_ID_MISMATCH`, `THIRD_PARTY_AUTH_ERROR`, other 4xx | permanent (configuration or payload bug) |

**5. Per-tenant credentials, encrypted.** `app:client-app:configure-fcm <id> <key.json>`
validates the service account and stores it with the same libsodium `SecretCipher` as VAPID keys.
Delivery reads it through the Shared `FcmCredentialsProvider` contract, so Delivery never sees
ClientApp internals. `FCM_SERVICE_ACCOUNT_FILE` is an optional deployment-wide fallback.

**6. Payload mapping.** Our neutral payload becomes `notification` (title/body, shown even when the
app is closed) plus `data` (strings only, an FCM rule) for deep links. TTL, urgency and topic map
to `android.ttl/priority/collapse_key` and `apns-expiration/priority/collapse-id`.

## Consequences

- The extensibility claim is now demonstrated: the diff touches only ClientApp (credentials),
  a new `Delivery/Infrastructure/Channel/Fcm` folder, config and tests.
- Tests never reach Google: `FakeGoogleApis` is the HttpClient `mock_response_factory`, and the
  test service account key is generated at bootstrap rather than committed.
- FCM topics and condition sends are out of scope: we address devices, the per-user fan-out
  stays ours (preferences, caps, quiet hours).
- APNs direct (without Firebase) would be a third `ChannelSender` with the same shape.
