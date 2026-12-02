# MTS Webhook

"Call Webhook" action for SuiteCRM AOW Workflows: when a workflow fires, send the record (and related
records) to any HTTP endpoint — n8n, Zapier, Make, or your own API.

## Features

- **Methods**: GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS; payload in body, query string or none (HEAD never has a body).
- **Payload** (JSON or form-urlencoded):
  `{"type": "<event>", "timestamp": "<ISO 8601 UTC>", "data": {"module", "id", "record": {...}, "relationships": {...}}}`
  - `record`: only the chosen fields (Field → JSON key), or every field when "Send all fields" is ticked — never all by default.
  - `relationships`: per relationship `{"link", "relationship", "module", "type": "one"|"many", "data"}` with `id` + chosen fields (max 100 records).
  - relate fields → `{"id", "name"}`, dates → ISO 8601.
- **Headers**: `webhook-id` / `webhook-timestamp` (idempotency), `X-Webhook-Event`, custom header rows.
- **Signatures**: Standard Webhooks (`webhook-signature: v1,…`, `whsec_` secrets) or HMAC-SHA256 header (GitHub style).
- **Authentication**: Basic, Digest, NTLM, Bearer / JWT, API key (header or query), OAuth 2.0 client credentials
  (token fetched and cached), optional client certificate (mTLS).
- **Credentials encrypted at rest** (AES-256-GCM). The key is generated on first use in
  `custom/include/MTS_Webhook/encryption_key.php` — **include it in backups**; it is not removed on uninstall.
  The edit form never shows a saved secret.
- Result per run in the workflow's *Processed* subpanel: 2xx = Complete, anything else = Failed (details in suitecrm.log).

## Package layout

| Path | Installed to |
|------|--------------|
| `custom/modules/AOW_Actions/actions/actionMTS_Webhook.{php,js,css}`, `MTS_WebhookSecrets.php` | same path |
| `custom/Extension/...` (action registration, labels EN/DE, encryption hook) | same path |
| `scripts/` | post install / uninstall (Quick Repair) |
| `tests/` | **not in the zip** — development tools |

## Development workflow

1. Change the files in the instance (`suitecrm8/public/legacy/...`).
2. Run the tests in the instance: `php custom/modules/AOW_Actions/actions/MTS_Webhook_tests/run_tests.php` (needs python3 + openssl).
3. `./sync_from_instance.sh [/path/to/suitecrm8]` — copies all package files (never the encryption key).
4. Bump `version` + `published_date` in `manifest.base.php`, add a `CHANGELOG.md` entry.
5. `php build.php` → `MTS_Webhook_<version>.zip`.

## Tests (`tests/MTS_Webhook_tests`)

Copy the folder to `public/legacy/custom/modules/AOW_Actions/actions/MTS_Webhook_tests/` of a dev instance.

- `run_tests.php` — end-to-end suite against `mock_server.py` (payload, relationships, signatures, all auth types incl.
  Digest/NTLM/mTLS/OAuth2, encryption, errors). CLI only.
- `create_test_workflows.php --url=https://<n8n>/webhook` — 13 `[MTS Webhook Test]` workflows (Contacts, trigger:
  save a Contact with Last Name "Webhook Test"); `--delete` removes them.
- `n8n_suitecrm_webhook_test.json` — importable n8n workflow (one endpoint per auth type + "Check request" node).
  Credentials to create in n8n are listed in its sticky note.
