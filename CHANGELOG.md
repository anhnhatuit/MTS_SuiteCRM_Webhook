# Changelog

## 1.1.0 — 2026-12-02

- License check removed: the action always sends, no license key or SuiteCRM Store validation needed.
- Removed the license module (`modules/MTS_Webhook`, Admin → MTS Webhook → License link); one package per release.

## 1.0.0 — 2026-09-27

First release.

- "Call Webhook" AOW workflow action: 7 HTTP methods, payload in body / query string / none, JSON or form-urlencoded.
- Standard envelope `{type, timestamp, data}`; chosen fields with JSON keys or "Send all fields"; related records with
  relationship metadata; relate fields as `{id, name}`, dates as ISO 8601.
- `webhook-id` / `webhook-timestamp` / `X-Webhook-Event` headers, custom header rows.
- Signatures: Standard Webhooks and HMAC-SHA256 header.
- Authentication: Basic, Digest, NTLM, Bearer/JWT, API key (header/query), OAuth 2.0 client credentials (cached token),
  client certificate (mTLS).
- Credentials encrypted at rest (AES-256-GCM, key file outside the database); saved secrets are masked in the form.
- EN / DE labels.
