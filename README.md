# SuiteCRM Webhook – "Call Webhook" Action for AOW Workflows (n8n, Zapier, Make, any API)

**MTS Webhook** is a free, open-source (MIT) SuiteCRM add-on that adds a **Call Webhook** action to SuiteCRM AOW Workflows.
When a workflow runs, it sends the record, and related records if you choose them, to any HTTP endpoint:
**n8n, Zapier, Make (Integromat), Power Automate** or your own REST API. You set it up with field pickers,
the same way as the other workflow actions, with no code.

Published by **[Mien Trung Soft](https://mientrungsoft.com/?utm_source=github&utm_medium=readme&utm_campaign=mts_webhook)**:
SuiteCRM consulting, implementation and plugins.

[![Download](https://img.shields.io/badge/download-v1.0.0-1565c0)](https://github.com/anhnhatuit/MTS_SuiteCRM_Webhook/raw/main/dist/MTS_Webhook_1.0.0.zip)
[![SuiteCRM 8](https://img.shields.io/badge/SuiteCRM-8.x-1565c0)](https://suitecrm.com)
[![License: MIT](https://img.shields.io/badge/license-MIT-green)](LICENSE.txt)
[![Donate via PayPal](https://img.shields.io/badge/donate-PayPal-0070ba)](https://paypal.me/nhatthieu)

![SuiteCRM workflow "Call Webhook" action: endpoint URL, JSON payload fields and related records](docs/images/call-webhook-request-payload.png)

---

## Why a webhook action for SuiteCRM?

"How do I call an external API or webhook from a SuiteCRM workflow?" comes up often on the SuiteCRM forums.
AOW Workflows can send emails, create records and modify records, but they have no built-in action for HTTP requests.
MTS Webhook adds that action, so SuiteCRM can trigger your automations whenever a record is created or updated
or matches a scheduled condition.

Typical uses:

- **SuiteCRM → n8n**: start an n8n workflow when a Lead, Contact, Opportunity or Case changes.
- **SuiteCRM → Zapier / Make**: sync records to Google Sheets, Slack, Mailchimp, accounting tools and more.
- **SuiteCRM → your API**: push data to an ERP, a data warehouse or a custom backend, with signed, authenticated requests.

## Features

### Request
- HTTP methods: **GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS**
- **JSON** or **form-urlencoded** body; payload in the body, in the query string (useful for GET) or not sent at all
- Custom event type (e.g. `contact.synced`); by default `<module>.created` / `<module>.updated`
- Custom header rows

### Payload
- You choose the fields and the JSON key for each one. **Nothing is sent unless you pick it.** A separate
  "Send all fields" option is available for trusted endpoints, and password fields are never sent.
- **Related records**: pick a relationship (e.g. Account, Opportunities) and the fields you need from it
  (up to 100 records per relationship)
- Relate fields are sent as `{id, name}`; dates are sent as ISO 8601 (UTC)

```json
{
  "type": "contacts.updated",
  "timestamp": "2026-09-27T09:16:31Z",
  "data": {
    "module": "Contacts",
    "id": "009386e7-...",
    "record": {
      "firstName": "Carol",
      "lastName": "Windom",
      "email": "carol@example.com",
      "account": { "id": "a1bf1149-...", "name": "JAB Funds Ltd." }
    },
    "relationships": {
      "opportunities": {
        "link": "opportunities",
        "relationship": "opportunities_contacts",
        "module": "Opportunities",
        "type": "many",
        "data": [
          { "id": "d791fd2a-...", "title": "JAB Funds Ltd. - 500 units", "amount": "5000", "closeDate": "2026-04-01" }
        ]
      }
    }
  }
}
```

### Authentication
- Basic, Digest, NTLM
- Bearer token / JWT
- API key in a header or in the query string
- **OAuth 2.0 client credentials**: the token is fetched from your token URL and cached until it expires
- Optional **client certificate (mTLS)**, combinable with any of the above

### Security
- `webhook-id` and `webhook-timestamp` headers on every request, so the receiver can drop duplicates
- Optional payload signing: **[Standard Webhooks](https://www.standardwebhooks.com/)** (`webhook-signature`,
  compatible with Svix-style verification) or an **HMAC-SHA256 header** (GitHub style, `sha256=<hex>`)
- Credentials (passwords, tokens, API keys, signing secrets) and custom header values are **encrypted at rest with
  AES-256-GCM**. Saved passwords, tokens, API keys and secrets are masked in the form and never shown again. Custom
  header values are shown as entered, so put tokens in the *Authentication* section rather than in a custom header.
- Redirects are not followed, and only `http`/`https` URLs are allowed

### Result
- A 2xx response marks the action *Complete* in the workflow's *Process Audit* list. Any other response marks it
  *Failed*, and the details are written to `suitecrm.log`.

## Requirements

- **SuiteCRM 8.x**, tested on 8.10.2. The action runs in the AOW Workflows module of the legacy layer.
- PHP with the `curl` and `openssl` extensions (standard in SuiteCRM installs)
- Admin access to *Module Loader*

## Installation

1. Download the installable package **[MTS_Webhook_1.0.0.zip](https://github.com/anhnhatuit/MTS_SuiteCRM_Webhook/raw/main/dist/MTS_Webhook_1.0.0.zip)** (folder [`dist/`](dist/)).
   Do not use GitHub's "Source code" archive: it cannot be installed with Module Loader.
2. In SuiteCRM, go to **Admin → Module Loader**, upload the ZIP and click **Install**.
   The installer runs a Quick Repair and Rebuild for you.
3. Go to **Admin → Workflow Manager**, create or edit a workflow, click **Add Action** and select **Call Webhook**.

> **Back up the encryption key.** On first use the add-on creates
> `public/legacy/custom/include/MTS_Webhook/encryption_key.php`. Include it in your backups. Without it, the saved
> credentials can no longer be decrypted and must be entered again. Uninstalling the add-on does not delete it.

### Upgrade

Install the new ZIP with **Admin → Module Loader**, the same way as a first install. Your workflows, their
Call Webhook settings and the encryption key are kept.

### Uninstall

1. **First deactivate or delete every workflow that uses the Call Webhook action.** SuiteCRM does not skip an action
   whose code has been removed: a remaining active workflow causes an error when it runs.
2. Go to **Admin → Module Loader** and uninstall *MTS Webhook*.

The encryption key file is kept, so the saved credentials still work if you install the add-on again.

### Troubleshooting

- **"Call Webhook" is not in the action list:** run **Admin → Repair → Quick Repair and Rebuild**, then reload the
  workflow.
- **The action shows *Failed*:** the reason (HTTP status, response, connection error) is written to `suitecrm.log`
  with the prefix `MTS_Webhook:`.
- **Nothing happens with *Only in the Scheduler*:** the SuiteCRM cron job must be running, see
  *Admin → Schedulers*.
- **"cannot decrypt a stored secret" in the log:** the encryption key file was changed or lost. Restore it from a
  backup, or enter the credentials again.

## Quick start: SuiteCRM → n8n

**1. Create the receiver in n8n.** Add a **Webhook** node (HTTP method POST), optionally with Header Auth
(e.g. `X-API-Key`), activate the workflow and copy its production URL.

**2. Create the workflow in SuiteCRM.** Go to **Admin → Workflow Manager → Create**, choose the module (e.g.
*Contacts*), set *Run* to *Only On Save* and add conditions if needed.

**3. Add the "Call Webhook" action.** Under *Actions*, click **Add Action**, select **Call Webhook**, then:
- paste the n8n URL and choose the method (POST) and content type (JSON);
- under *Payload*, add the fields to send and the JSON key for each one, e.g. `first_name → firstName`, `email1 → email`;
- under *Related Records*, add relationships such as *Accounts* or *Opportunities* and choose their fields.

The form looks like the screenshot at the top of this page.

**4. Set authentication and signing.** Pick the authentication type that your endpoint expects (here: API key in
the `X-API-Key` header), add custom headers if needed and, optionally, a **Standard Webhooks** signature with a
secret. Saved passwords, tokens and secrets are stored encrypted and are not shown again.

![Call Webhook authentication, custom headers and Standard Webhooks signature settings](docs/images/call-webhook-auth-signature.png)

**5. Save and test.** Save the workflow, then create or edit a Contact. The request arrives in n8n. Each run is
listed in the workflow's **Process Audit** subpanel: *Complete* for a 2xx response, *Failed* otherwise (details
in `suitecrm.log`).

![Workflow Process Audit subpanel showing completed webhook calls](docs/images/workflow-process-audit.png)

### Verifying the signature (Node.js)

```js
const crypto = require('crypto');
// Standard Webhooks: "v1," + base64(HMAC-SHA256(key, `${id}.${timestamp}.${rawBody}`))
// A secret that starts with "whsec_" is base64-decoded first.
function verify(secret, headers, rawBody) {
  const key = secret.startsWith('whsec_') ? Buffer.from(secret.slice(6), 'base64') : secret;
  const signed = `${headers['webhook-id']}.${headers['webhook-timestamp']}.${rawBody}`;
  const expected = 'v1,' + crypto.createHmac('sha256', key).update(signed).digest('base64');
  return headers['webhook-signature'] === expected;
}
```

## FAQ

**Can SuiteCRM send webhooks without this add-on?**
Not from AOW Workflows. You would need custom code, such as a logic hook. MTS Webhook gives you a configurable
workflow action instead.

**Does it work with Zapier and Make?**
Yes. Use the "Catch Hook" URL (Zapier) or the "Custom webhook" URL (Make) as the webhook URL.

**Is the webhook sent in the background?**
It runs where the workflow runs. With *On Save* the request is sent while the record is saved (10-second
timeout). With *Only in the Scheduler* it is sent by the SuiteCRM cron job.

**Does it modify SuiteCRM core files?**
No. Everything is installed under `custom/` through the Extension Framework, and it is upgrade-safe.

**Is it really free?**
Yes, there is no license key and no feature limit. If it saves you time, please consider a
[donation](#support-the-project).

## Commercial plugins & services

Need more for SuiteCRM? Mien Trung Soft builds SuiteCRM plugins (Kanban, Email Client, Sales Path, Organisation
Chart, Field Access Control, AI tools and more) and provides SuiteCRM implementation, customization and integration
services.

- 🛒 **Plugin store:** [store.mientrungsoft.com](https://store.mientrungsoft.com/?utm_source=github&utm_medium=readme&utm_campaign=mts_webhook)
- 🌐 **Website:** [mientrungsoft.com](https://mientrungsoft.com/?utm_source=github&utm_medium=readme&utm_campaign=mts_webhook)

## Contact

- 📧 Email: [anhnhatuit@gmail.com](mailto:anhnhatuit@gmail.com)
- 📞 Phone / Zalo / WhatsApp: [+84 973 131 884](https://wa.me/84973131884)
- 🐞 Bugs and feature requests: [GitHub Issues](https://github.com/anhnhatuit/MTS_SuiteCRM_Webhook/issues).
  Please include your SuiteCRM and PHP versions, the workflow configuration and the relevant lines from `suitecrm.log`.

## Support the project

MTS Webhook is free. If it saves you time or money, a donation helps keep it maintained:

[![Donate via PayPal](https://img.shields.io/badge/Donate-PayPal-0070ba?style=for-the-badge&logo=paypal)](https://paypal.me/nhatthieu)

Thank you for supporting free SuiteCRM tools! ⭐ Starring the repository also helps other SuiteCRM users find it.

## License

MTS Webhook is open source under the [MIT License](LICENSE.txt): free to use, modify and distribute, including in
commercial and client projects. Please keep the copyright notice.

---

*Developers: see [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) for the package layout, build steps and the test suite.*
