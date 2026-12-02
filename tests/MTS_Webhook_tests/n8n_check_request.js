// n8n Code node "Check request" (Run Once for All Items).
// Checks each request sent by the SuiteCRM "[MTS Webhook Test]" workflows (create_test_workflows.php)
// and outputs { case, passed, problems, ... }. Authentication itself is enforced by the Webhook nodes.
// Secrets must match create_test_workflows.php.
const STANDARD_SECRET = 'whsec_' + Buffer.from('mts-n8n-test-secret-2026').toString('base64');
const HMAC_SECRET = 'hmac-test-secret';

let crypto = null;
try { crypto = require('crypto'); } catch (e) { /* signature checks become "not verifiable" */ }

const EXPECT = {
  '01-basic-post-fields': { method: 'POST', type: 'json', record: ['firstName', 'lastName', 'email', 'mobile', 'account', 'createdAt'] },
  '02-basic-get-query': { method: 'GET', type: 'query', record: ['firstName', 'lastName'] },
  '03-basic-put-form-hmac': { method: 'PUT', type: 'form', signature: 'hmac' },
  '04-basic-patch-all-fields': { method: 'PATCH', type: 'json', minFields: 20 },
  '05-basic-delete-event': { method: 'DELETE', type: 'json', event: 'contact.removed' },
  '06-basic-head-query': { method: 'HEAD', type: 'query', record: ['lastName'] },
  '07-apikey-relationships-signed': { method: 'POST', type: 'json', signature: 'standard', relationships: ['account', 'opportunities'] },
  '08-bearer': { method: 'POST', type: 'json', record: ['lastName'] },
  '09-jwt': { method: 'POST', type: 'json', record: ['lastName'] },
  '10-oauth2-client-credentials': { method: 'POST', type: 'json', record: ['lastName'] },
  '11-apikey-query': { method: 'POST', type: 'json', record: ['lastName'] },
};

async function rawBody(item, index) {
  // With the Webhook "Raw Body" option the exact bytes are in binary "data".
  try {
    if (item.binary && item.binary.data) {
      return (await this.helpers.getBinaryDataBuffer(index, 'data')).toString('utf8');
    }
  } catch (e) { /* fall back below */ }
  const body = item.json.body;
  if (body === undefined || body === null || (typeof body === 'object' && Object.keys(body).length === 0)) return '';
  return typeof body === 'string' ? body : JSON.stringify(body);
}

const out = [];
const items = $input.all();
for (let i = 0; i < items.length; i++) {
  const item = items[i];
  const h = item.json.headers || {};
  const query = item.json.query || {};
  const testCase = query.case || h['x-test-case'] || '(unknown)';
  if (item.json._status && item.json._status !== 200) {
    out.push({ json: { case: testCase, passed: false, problems: ['rejected by the API key check (HTTP ' + item.json._status + ')'] } });
    continue;
  }
  if (testCase.includes('-negative-')) {
    out.push({ json: { case: testCase, passed: false, problems: ['should have been rejected by the Webhook authentication'] } });
    continue;
  }
  const exp = EXPECT[testCase];
  const problems = [];
  const raw = await rawBody.call(this, item, i);

  let payload = null;
  const ct = (h['content-type'] || '').split(';')[0];
  if (exp && exp.type === 'query') {
    payload = query;
  } else if (ct === 'application/json') {
    try { payload = raw ? JSON.parse(raw) : item.json.body; } catch (e) { problems.push('body is not valid JSON'); }
  } else {
    payload = item.json.body;
  }
  // Form bodies use PHP-style keys ("data[record][lastName]"); some n8n versions keep them flat.
  if (payload && !payload.data && Object.keys(payload).some(k => k.includes('['))) {
    const nested = {};
    for (const [key, value] of Object.entries(payload)) {
      const parts = key.replace(/\]/g, '').split('[');
      let node = nested;
      parts.slice(0, -1).forEach(p => { node = node[p] = node[p] || {}; });
      node[parts[parts.length - 1]] = value;
    }
    payload = nested;
  }
  payload = payload || {};
  const data = payload.data || {};
  const record = data.record || {};

  if (!exp) problems.push('unknown test case ' + testCase);
  if (!/^msg_[0-9a-f]{32}$/.test(h['webhook-id'] || '')) problems.push('webhook-id missing/invalid');
  if (!/^\d+$/.test(h['webhook-timestamp'] || '')) problems.push('webhook-timestamp missing');
  if (h['x-test-case'] !== testCase) problems.push('X-Test-Case header mismatch');

  let signature = 'n/a';
  if (exp) {
    if (exp.type === 'json' && ct !== 'application/json') problems.push('content-type ' + (ct || '-'));
    if (exp.type === 'form' && ct !== 'application/x-www-form-urlencoded') problems.push('content-type ' + (ct || '-'));
    if (!payload.type) problems.push('payload "type" missing');
    if (exp.event && payload.type !== exp.event) problems.push('event ' + payload.type + ' != ' + exp.event);
    if (data.module !== 'Contacts' || !data.id) problems.push('data.module / data.id missing');
    for (const key of exp.record || []) if (!(key in record)) problems.push('record.' + key + ' missing');
    if (exp.minFields && Object.keys(record).length < exp.minFields) problems.push('send all fields: only ' + Object.keys(record).length + ' fields');
    for (const key of exp.relationships || []) {
      const rel = (data.relationships || {})[key];
      if (!rel || !rel.link || !rel.module || !rel.type || !('data' in rel)) problems.push('relationships.' + key + ' missing/incomplete');
    }

    if (exp.signature === 'standard') {
      if (!crypto) signature = 'not verifiable (crypto module not available)';
      else {
        const key = Buffer.from(STANDARD_SECRET.slice(6), 'base64');
        const signed = h['webhook-id'] + '.' + h['webhook-timestamp'] + '.' + raw;
        const expected = 'v1,' + crypto.createHmac('sha256', key).update(signed).digest('base64');
        signature = h['webhook-signature'] === expected ? 'valid' : 'INVALID';
        if (signature === 'INVALID') problems.push('webhook-signature invalid');
      }
    } else if (exp.signature === 'hmac') {
      if (!crypto) signature = 'not verifiable (crypto module not available)';
      else if (!(item.binary && item.binary.data)) signature = 'not verifiable (enable Raw Body on the Webhook node)';
      else {
        const expected = 'sha256=' + crypto.createHmac('sha256', HMAC_SECRET).update(raw).digest('hex');
        signature = h['x-hub-signature-256'] === expected ? 'valid' : 'INVALID';
        if (signature === 'INVALID') problems.push('X-Hub-Signature-256 invalid');
      }
    }
  }

  out.push({
    json: {
      case: testCase,
      passed: problems.length === 0,
      problems,
      event: payload.type || null,
      contentType: ct || '-',
      signature,
      webhookId: h['webhook-id'],
      record,
      relationships: data.relationships || null,
    },
  });
}
return out;
