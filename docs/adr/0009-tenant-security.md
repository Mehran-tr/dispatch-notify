# ADR-0009: Tenant security: request signing, per-app VAPID keys, encryption at rest, rate limits

- Status: Accepted
- Date: 2026-11-30

## Context

An API key alone is a bearer token. Anyone who sees it in a log or a proxy can send
notifications as the tenant. Sharing one VAPID key pair across tenants couples them: a rotation
or a push-service block hits everyone. One noisy tenant can also starve the others and burn the
push providers' rate limits.

## Decision

**HMAC request signing.** `X-Signature: v1=HMAC-SHA256(secret, ts \n METHOD \n path?query \n sha256(body))`
plus `X-Signature-Timestamp`.
- Rejected when the timestamp is outside ±5 min, or when the signature was already seen (replay
  guard in Redis for 10 min).
- Mandatory for apps created with `--require-signing`. Optional but always verified for others,
  so browser demos, which can't keep a secret, still work.

**Per-app VAPID keys.** These are generated at app creation. The private key is encrypted, and the
public key is served by `GET /v1/web-push/public-key`, so clients never hard-code it. Senders get
keys through the `VapidKeyProvider` contract, which falls back to the deployment keys for apps
created before v0.4.

**Encryption at rest.** Secrets the service must *use* (signing secret, VAPID private key) are
stored with libsodium secretbox (`v1:` versioned, random nonce, `APP_ENCRYPTION_KEY`). The API key,
which only needs to be *checked*, stays a SHA-256 hash. The domain only sees ciphertext; encryption
is an Application port.

**Rate limits.** There is a per-tenant sliding window (default 600 requests per minute) in Redis,
shared by every API node. Every `/v1` response carries `X-RateLimit-*` headers, and over-limit
requests get `429` with `Retry-After`.

## Consequences

- Clients that sign must sign the exact path and body bytes they send. Docs and tests pin the
  canonical form.
- Losing `APP_ENCRYPTION_KEY` means re-creating app secrets. The `v1:` prefix leaves room for key
  rotation (decrypt with the old key, re-encrypt with the new one).
- Redis becomes a dependency of the API. It holds only counters and seen signatures, so losing it
  resets windows; it doesn't lose data.
