# ADR-0003: API keys: random, hashed, shown once

- Status: Accepted
- Date: 2026-11-23

## Context

Callers are backend services (client apps), not humans. Authentication runs on every request, so it
must be cheap, and a database leak must not expose usable credentials.

## Decision

- Keys are `dn_` + 32 random bytes (hex). Only the **SHA-256 hash** is stored, and the key is shown
  once at creation (`app:client-app:create`).
- A fast hash is correct here: unlike passwords, a 256-bit random key cannot be brute-forced, and the
  hash allows an indexed O(1) lookup.
- The `/v1` firewall is stateless. A custom authenticator turns the key into a `ClientAppUser`
  principal, and controllers take the tenant from it, never from the request body.

## Consequences

- Rotation means creating a new key. Multiple active keys per app are planned for v0.4, together
  with **HMAC request signing**, which also protects against replay.
- The demo PWA holds an API key only for local demos. In production, the client app's backend
  registers subscriptions on behalf of its logged-in users.
