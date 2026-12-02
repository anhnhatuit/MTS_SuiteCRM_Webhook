# Development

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
3. `./sync_from_instance.sh /path/to/suitecrm8` — copies all package files (never the encryption key).
4. Bump `version` + `published_date` in `manifest.base.php`, add a `CHANGELOG.md` entry.
5. `php build.php` → `MTS_Webhook_<version>.zip`, then copy it to `dist/` (the only zip tracked in git) and update
   the download links in `README.md`.

## Tests (`tests/MTS_Webhook_tests`)

Copy the folder to `public/legacy/custom/modules/AOW_Actions/actions/MTS_Webhook_tests/` of a dev instance.

- `run_tests.php` — end-to-end suite against `mock_server.py` (payload, relationships, signatures, all auth types incl.
  Digest/NTLM/mTLS/OAuth2, encryption, errors). CLI only.
- `create_test_workflows.php --url=https://<n8n>/webhook` — 13 `[MTS Webhook Test]` workflows (Contacts, trigger:
  save a Contact with Last Name "Webhook Test"); `--delete` removes them.
- `n8n_suitecrm_webhook_test.json` — importable n8n workflow (one endpoint per auth type + "Check request" node).
  Credentials to create in n8n are listed in its sticky note.
  Signature checks in the "Check request" node need Node's `crypto` module: on self-hosted n8n set
  `NODE_FUNCTION_ALLOW_BUILTIN=crypto`, otherwise the result shows "not verifiable".
