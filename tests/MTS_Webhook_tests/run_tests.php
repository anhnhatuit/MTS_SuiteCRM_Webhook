<?php
/**
 * End-to-end tests for the "Call Webhook" workflow action (actionMTS_Webhook).
 *
 * Runs actionMTS_Webhook::run_action() for real against mock_server.py and checks what the
 * receiver got: headers, body, signatures (verified independently), auth, relationships, errors.
 * Uses an existing Contact read from the DB; nothing is saved.
 *
 * Usage (from public/legacy):
 *   php custom/modules/AOW_Actions/actions/MTS_Webhook_tests/run_tests.php [--verbose] [--filter=text]
 * Requires: python3, openssl.
 */
if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}

$options = getopt('', array('verbose', 'filter:'));
$verbose = isset($options['verbose']);
$filter = isset($options['filter']) ? (string)$options['filter'] : '';

// ── Test certificates (CA, server, client) for mTLS; PHP cURL must trust the test CA ──
$certDir = sys_get_temp_dir() . '/mts_webhook_tests_certs';
if (!is_file($certDir . '/client.pem')) {
    @mkdir($certDir, 0700, true);
    $o = 'openssl';
    $d = escapeshellarg($certDir);
    $run = function ($cmd) {
        exec($cmd . ' 2>&1', $out, $code);
        if ($code !== 0) {
            fwrite(STDERR, "openssl failed: $cmd\n" . implode("\n", $out) . "\n");
            exit(1);
        }
    };
    $run("$o req -x509 -newkey rsa:2048 -nodes -days 3650 -subj /CN=MTS-Test-CA -keyout $d/ca.key -out $d/ca.pem");
    file_put_contents($certDir . '/san.ext', "subjectAltName=IP:127.0.0.1,DNS:localhost\n");
    $run("$o req -newkey rsa:2048 -nodes -subj /CN=127.0.0.1 -keyout $d/server.key -out $d/server.csr");
    $run("$o x509 -req -in $d/server.csr -CA $d/ca.pem -CAkey $d/ca.key -CAcreateserial -days 3650 -extfile $d/san.ext -out $d/server.pem");
    $run("$o req -newkey rsa:2048 -nodes -subj /CN=crm-client -keyout $d/client.key -out $d/client.csr");
    $run("$o x509 -req -in $d/client.csr -CA $d/ca.pem -CAkey $d/ca.key -CAcreateserial -days 3650 -out $d/client.pem");
}
if (ini_get('curl.cainfo') !== $certDir . '/ca.pem') {
    // curl.cainfo is a system-level ini setting: re-run this script with it.
    $cmd = escapeshellarg(PHP_BINARY) . ' -d ' . escapeshellarg('curl.cainfo=' . $certDir . '/ca.pem') . ' ' . escapeshellarg(__FILE__);
    foreach (array_slice($argv, 1) as $arg) {
        $cmd .= ' ' . escapeshellarg($arg);
    }
    passthru($cmd, $code);
    exit($code);
}

// ── SuiteCRM bootstrap ──
define('sugarEntry', true);
chdir(realpath(__DIR__ . '/../../../../..'));
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/index.php';
require_once 'include/entryPoint.php';
require_once 'custom/modules/AOW_Actions/actions/actionMTS_Webhook.php';
$GLOBALS['current_user'] = BeanFactory::getBean('Users', '1');

// ── Mock server ──
$port = 18897;
$tlsPort = 18898;
$base = "http://127.0.0.1:$port";
$tlsBase = "https://127.0.0.1:$tlsPort";
$server = proc_open(
    array('python3', __DIR__ . '/mock_server.py', '--port', (string)$port, '--tls-port', (string)$tlsPort, '--cert-dir', $certDir),
    array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
    $pipes
);
if (!is_resource($server) || trim((string)fgets($pipes[1])) !== 'ready') {
    fwrite(STDERR, "Mock server did not start:\n" . stream_get_contents($pipes[2]) . "\n");
    exit(1);
}
register_shutdown_function(function () use ($server) {
    proc_terminate($server);
});

$mock = function ($method = 'GET') use ($base) {
    $ctx = stream_context_create(array('http' => array('method' => $method, 'ignore_errors' => true)));
    return json_decode((string)file_get_contents($base . '/_requests', false, $ctx), true);
};

// ── Test record: a Contact with an account (and ideally opportunities) ──
$db = DBManagerFactory::getInstance();
$row = $db->fetchOne("SELECT c.id FROM contacts c
    JOIN accounts_contacts ac ON ac.contact_id = c.id AND ac.deleted = 0
    JOIN opportunities_contacts oc ON oc.contact_id = c.id AND oc.deleted = 0
    WHERE c.deleted = 0 LIMIT 1")
    ?: $db->fetchOne("SELECT c.id FROM contacts c JOIN accounts_contacts ac ON ac.contact_id = c.id AND ac.deleted = 0 WHERE c.deleted = 0 LIMIT 1");
if (empty($row['id'])) {
    fwrite(STDERR, "Needs at least one Contact linked to an Account.\n");
    exit(1);
}
$contactId = $row['id'];
$contact = function () use ($contactId) {
    BeanFactory::unregisterBean('Contacts', $contactId);
    return BeanFactory::getBean('Contacts', $contactId);
};

// ── Mini runner ──
$results = array('pass' => 0, 'fail' => 0);
$fail = function ($message) {
    throw new RuntimeException($message);
};
$check = function ($condition, $message) use ($fail) {
    if (!$condition) {
        $fail($message);
    }
};
$same = function ($expected, $actual, $message) use ($fail) {
    if ($expected !== $actual) {
        $fail($message . "\n      expected: " . json_encode($expected, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            . "\n      actual:   " . json_encode($actual, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
};
$test = function ($name, callable $fn) use (&$results, $filter, $verbose, $mock) {
    if ($filter !== '' && stripos($name, $filter) === false) {
        return;
    }
    $mock('DELETE');
    echo str_pad('  ' . $name, 62, '.') . ' ';
    try {
        $fn();
        $results['pass']++;
        echo "PASS\n";
    } catch (Throwable $e) {
        $results['fail']++;
        echo "FAIL\n      " . $e->getMessage() . "\n";
        if ($verbose) {
            echo '      requests: ' . json_encode($mock(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        }
    }
};

/** Run the action; returns [result, the single recorded /echo-like request, all requests]. */
$send = function (array $params, $bean = null, $inSave = true) use ($contact, $mock, $base) {
    $params += array('url' => $base . '/echo');
    $action = new actionMTS_Webhook('test');
    $ok = $action->run_action($bean ?: $contact(), $params, $inSave);
    $all = $mock();
    $hits = array_values(array_filter($all, function ($r) {
        return $r['path'] !== '/token';
    }));
    return array($ok, $hits ? end($hits) : null, $all);
};
$json = function ($request) use ($fail) {
    $data = json_decode($request['body'] ?? '', true);
    if (!is_array($data)) {
        $fail('Body is not valid JSON: ' . substr((string)($request['body'] ?? ''), 0, 200));
    }
    return $data;
};

echo "MTS Webhook action tests (Contact $contactId)\n";

// ═════════════ Payload ═════════════
echo "\nPayload\n";

$test('standard envelope: type, timestamp, data.module/id/record', function () use ($send, $json, $check, $same, $contactId) {
    list($ok, $req) = $send(array());
    $check($ok === true, 'run_action should return true');
    $body = $json($req);
    $same(array('type', 'timestamp', 'data'), array_keys($body), 'top-level keys');
    $check((bool)preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $body['timestamp']), 'timestamp must be ISO 8601 UTC');
    $same('Contacts', $body['data']['module'], 'data.module');
    $same($contactId, $body['data']['id'], 'data.id');
    $same('POST', $req['method'], 'default method');
    $same('application/json', $req['headers']['content-type'], 'content type');
});

$test('event type: updated / created / custom', function () use ($send, $json, $same, $contact) {
    list(, $req) = $send(array());
    $same('contacts.updated', $json($req)['type'], 'existing record (fetched_row set)');
    $same('contacts.updated', $req['headers']['x-webhook-event'], 'X-Webhook-Event header');

    $bean = $contact();
    $bean->fetched_row = false;
    list(, $req) = $send(array(), $bean);
    $same('contacts.created', $json($req)['type'], 'new record');

    list(, $req) = $send(array('event_type' => 'crm.contact.synced'));
    $same('crm.contact.synced', $json($req)['type'], 'custom event type');
});

$test('no field chosen + send all off => record {} (never all fields)', function () use ($send, $json, $check) {
    list(, $req) = $send(array('send_all_fields' => '0'));
    $check(strpos($req['body'], '"record":{}') !== false, 'record must be an empty object');
});

$test('chosen fields with JSON keys only', function () use ($send, $json, $same, $contact) {
    list(, $req) = $send(array('field_name' => array('last_name', 'email1'), 'field_key' => array('lastName', '')));
    $bean = $contact();
    $same(array('lastName' => $bean->last_name, 'email1' => $bean->email1), $json($req)['data']['record'], 'record');
});

$test('send all fields: every DB field, no password/link', function () use ($send, $json, $check) {
    list(, $req) = $send(array('send_all_fields' => '1', 'field_name' => array('last_name'), 'field_key' => array('x')));
    $record = $json($req)['data']['record'];
    $check(count($record) > 20, 'expected many fields, got ' . count($record));
    $check(isset($record['last_name']) && !isset($record['x']), 'field rows must be ignored when sending all');
    $check(!isset($record['accounts']) && !isset($record['user_hash']), 'no link / password fields');
});

$test('relate field => {id, name}; datetime => ISO 8601 UTC', function () use ($send, $json, $check) {
    list(, $req) = $send(array('field_name' => array('account_name', 'date_entered'), 'field_key' => array('account', 'created')));
    $record = $json($req)['data']['record'];
    $check(isset($record['account']['id'], $record['account']['name']), 'account must be {id, name}');
    $check((bool)preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', (string)$record['created']), 'date_entered ISO: ' . $record['created']);
});

$test('special characters stay valid JSON', function () use ($send, $json, $same, $contact) {
    $bean = $contact();
    $bean->last_name = 'Nguyễn "A" & <b>\\';
    list(, $req) = $send(array('field_name' => array('last_name'), 'field_key' => array('')), $bean);
    $same('Nguyễn "A" & <b>\\', $json($req)['data']['record']['last_name'], 'value round-trip');
});

$test('params encoded by SuiteCRM (securexss) are decoded', function () use ($send, $same, $base) {
    list(, $req) = $send(array(
        'url' => securexss($base . '/echo?a=1&b=2'),
        'header_name' => array('X-Quote'),
        'header_value' => array(securexss('say "hi" <x>')),
    ));
    $same('a=1&b=2', $req['query'], 'URL query');
    $same('say "hi" <x>', $req['headers']['x-quote'], 'header value');
});

$test('form-urlencoded body', function () use ($send, $same, $check) {
    list(, $req) = $send(array('content_type' => 'application/x-www-form-urlencoded', 'field_name' => array('last_name'), 'field_key' => array('ln')));
    $same('application/x-www-form-urlencoded', $req['headers']['content-type'], 'content type');
    parse_str($req['body'], $form);
    $check(isset($form['type'], $form['data']['module'], $form['data']['record']['ln']), 'form fields: ' . $req['body']);
});

$test('all 7 HTTP methods (as n8n); HEAD never carries a body', function () use ($send, $same, $check) {
    foreach (array('GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS') as $method) {
        list($ok, $req) = $send(array('method' => $method));
        $same(array(true, $method), array($ok, $req['method']), $method);
        if ($method === 'HEAD') {
            $check($req['body'] === '' && !isset($req['headers']['content-type']), 'HEAD: no body / Content-Type');
        } else {
            $check(strpos($req['body'], '{"type":"contacts.updated"') === 0, "$method body");
        }
    }
});

$test('HEAD with payload in query string still delivers the data', function () use ($send, $same) {
    list($ok, $req) = $send(array('method' => 'HEAD', 'payload_in' => 'query'));
    parse_str($req['query'], $q);
    $same(array(true, 'contacts.updated'), array($ok, $q['type'] ?? null), 'ok / type in query');
});

$test('payload in query string (GET): same data, no body/Content-Type', function () use ($send, $same, $check, $base) {
    list($ok, $req) = $send(array('url' => $base . '/echo?x=1', 'method' => 'GET', 'payload_in' => 'query',
        'field_name' => array('last_name'), 'field_key' => array('ln')));
    parse_str($req['query'], $q);
    $same(array(true, 'GET', ''), array($ok, $req['method'], $req['body']), 'ok / method / empty body');
    $check(($q['x'] ?? '') === '1' && ($q['type'] ?? '') === 'contacts.updated' && isset($q['data']['record']['ln']), 'query: ' . $req['query']);
    $check(!isset($req['headers']['content-type']), 'no Content-Type without body');
});

$test('payload none: HEAD / OPTIONS / POST ping without data', function () use ($send, $same, $check) {
    foreach (array('HEAD', 'OPTIONS', 'POST') as $method) {
        list($ok, $req) = $send(array('method' => $method, 'payload_in' => 'none'));
        $same(array(true, $method, '', ''), array($ok, $req['method'], $req['body'], $req['query']), $method);
        $check(isset($req['headers']['webhook-id']), "$method still sends webhook headers");
    }
});

$test('signature over empty body when payload is not in body', function () use ($send, $same) {
    list(, $req) = $send(array('method' => 'GET', 'payload_in' => 'query', 'signature_type' => 'standard', 'signing_secret' => 'k'));
    $h = $req['headers'];
    $same('v1,' . base64_encode(hash_hmac('sha256', $h['webhook-id'] . '.' . $h['webhook-timestamp'] . '.', 'k', true)), $h['webhook-signature'] ?? null, 'signature');
});

// ═════════════ Relationships ═════════════
echo "\nRelationships\n";

$test('link metadata + chosen related fields', function () use ($send, $json, $check, $same) {
    list(, $req) = $send(array(
        'link_name' => array('accounts'),
        'link_key' => array('account'),
        'link_field_name' => array(array('name', 'assigned_user_name')),
        'link_field_key' => array(array('', 'owner')),
    ));
    $rel = $json($req)['data']['relationships']['account'] ?? null;
    $check(is_array($rel), 'relationships.account missing');
    $same(array('link', 'relationship', 'module', 'type', 'data'), array_keys($rel), 'relationship keys');
    $same(array('accounts', 'accounts_contacts', 'Accounts'), array($rel['link'], $rel['relationship'], $rel['module']), 'metadata');
    $check(in_array($rel['type'], array('one', 'many'), true), 'type');
    $item = $rel['type'] === 'many' ? $rel['data'][0] : $rel['data'];
    $same(array('id', 'name', 'owner'), array_keys($item), 'related record keys (id + chosen only)');
});

$test('many relationship => array (empty => [])', function () use ($send, $json, $check) {
    list(, $req) = $send(array('link_name' => array('opportunities', 'leads'), 'link_key' => array('', 'leadList'),
        'link_field_name' => array(array('name'), array()), 'link_field_key' => array(array(''), array())));
    $rels = $json($req)['data']['relationships'];
    $check($rels['opportunities']['type'] === 'many' && is_array($rels['opportunities']['data']), 'opportunities array');
    $check(strpos($req['body'], '"leadList":{"link":"leads"') !== false && $rels['leadList']['data'] === array(), 'empty list must be []');
});

$test('invalid / non-link relationship is skipped', function () use ($send, $json, $check) {
    list($ok, $req) = $send(array('link_name' => array('nope', 'last_name'), 'link_key' => array('a', 'b')));
    $check($ok && !isset($json($req)['data']['relationships']), 'no relationships key expected');
});

// ═════════════ Headers & signatures ═════════════
echo "\nHeaders & signatures\n";

$test('webhook-id / webhook-timestamp / User-Agent always sent', function () use ($send, $check) {
    list(, $req) = $send(array());
    $h = $req['headers'];
    $check((bool)preg_match('/^msg_[0-9a-f]{32}$/', $h['webhook-id'] ?? ''), 'webhook-id');
    $check(abs((int)($h['webhook-timestamp'] ?? 0) - time()) < 30, 'webhook-timestamp (unix seconds)');
    $check(($h['user-agent'] ?? '') === 'SuiteCRM-Webhook/1.0', 'User-Agent');
});

$test('custom header rows (invalid names ignored)', function () use ($send, $same, $check) {
    list(, $req) = $send(array('header_name' => array('X-Tenant', 'Bad Name', ''), 'header_value' => array('acme', 'x', 'y')));
    $same('acme', $req['headers']['x-tenant'] ?? null, 'X-Tenant');
    $check(!isset($req['headers']['bad name']), 'header with space must be ignored');
});

$test('Standard Webhooks signature (whsec_ secret) verifies', function () use ($send, $same) {
    $key = random_bytes(24);
    list(, $req) = $send(array('signature_type' => 'standard', 'signing_secret' => 'whsec_' . base64_encode($key)));
    $h = $req['headers'];
    $expected = 'v1,' . base64_encode(hash_hmac('sha256', $h['webhook-id'] . '.' . $h['webhook-timestamp'] . '.' . $req['body'], $key, true));
    $same($expected, $h['webhook-signature'] ?? null, 'webhook-signature');
});

$test('Standard Webhooks signature (plain secret) verifies', function () use ($send, $same) {
    list(, $req) = $send(array('signature_type' => 'standard', 'signing_secret' => 'plain-secret'));
    $h = $req['headers'];
    $expected = 'v1,' . base64_encode(hash_hmac('sha256', $h['webhook-id'] . '.' . $h['webhook-timestamp'] . '.' . $req['body'], 'plain-secret', true));
    $same($expected, $h['webhook-signature'] ?? null, 'webhook-signature');
});

$test('HMAC header signature (default + custom header name)', function () use ($send, $same) {
    list(, $req) = $send(array('signature_type' => 'hmac', 'signing_secret' => 's1'));
    $same('sha256=' . hash_hmac('sha256', $req['body'], 's1'), $req['headers']['x-hub-signature-256'] ?? null, 'X-Hub-Signature-256');
    list(, $req) = $send(array('signature_type' => 'hmac', 'signing_secret' => 's1', 'signature_header' => 'X-Signature'));
    $same('sha256=' . hash_hmac('sha256', $req['body'], 's1'), $req['headers']['x-signature'] ?? null, 'X-Signature');
});

$test('no signature when type none or secret empty', function () use ($send, $check) {
    list(, $req) = $send(array('signature_type' => 'none', 'signing_secret' => 'x'));
    list(, $req2) = $send(array('signature_type' => 'standard', 'signing_secret' => ''));
    $check(!isset($req['headers']['webhook-signature']) && !isset($req2['headers']['webhook-signature']), 'no signature header');
});

// ═════════════ Authentication ═════════════
echo "\nAuthentication\n";

$test('Basic', function () use ($send, $same) {
    list($ok, $req) = $send(array('auth_type' => 'basic', 'auth_username' => 'u1', 'auth_password' => 'p1'));
    $same(array(true, 'Basic ' . base64_encode('u1:p1')), array($ok, $req['headers']['authorization'] ?? null), 'Authorization');
});

$test('Digest (valid + wrong password)', function () use ($send, $same, $base) {
    list($ok, $req) = $send(array('url' => $base . '/digest', 'auth_type' => 'digest', 'auth_username' => 'u1', 'auth_password' => 'p1'));
    $same(array(true, true), array($ok, $req['digest_valid'] ?? null), 'valid credentials');
    list($ok) = $send(array('url' => $base . '/digest', 'auth_type' => 'digest', 'auth_username' => 'u1', 'auth_password' => 'bad'));
    $same(false, $ok, 'wrong password must fail');
});

$test('NTLM 3-message handshake', function () use ($send, $same, $base) {
    list($ok, $req) = $send(array('url' => $base . '/ntlm', 'auth_type' => 'ntlm', 'auth_username' => 'u1', 'auth_password' => 'p1'));
    $same(array(true, true, true), array($ok, $req['ntlm_type3'] ?? null, $req['ntlm_user'] ?? null), 'ok / type-3 / user');
    $same(true, strlen($req['body']) > 0, 'body delivered after handshake');
});

$test('Bearer token', function () use ($send, $same) {
    list(, $req) = $send(array('auth_type' => 'bearer', 'auth_token' => 'eyJ.jwt.sig'));
    $same('Bearer eyJ.jwt.sig', $req['headers']['authorization'] ?? null, 'Authorization');
});

$test('API key in header', function () use ($send, $same) {
    list(, $req) = $send(array('auth_type' => 'api_key', 'api_key_in' => 'header', 'api_key_name' => 'X-API-Key', 'api_key_value' => 'k-1'));
    $same('k-1', $req['headers']['x-api-key'] ?? null, 'X-API-Key');
});

$test('API key in query (encoded, keeps existing query)', function () use ($send, $same, $base) {
    list(, $req) = $send(array('url' => $base . '/echo?a=1', 'auth_type' => 'api_key', 'api_key_in' => 'query',
        'api_key_name' => 'api_key', 'api_key_value' => 'k 1&2'));
    $same('a=1&api_key=k%201%262', $req['query'], 'query string');
});

$oauth = array('auth_type' => 'oauth2_cc', 'oauth_token_url' => $base . '/token', 'oauth_client_id' => 'cid',
    'oauth_client_secret' => securexss('c:s&cret'), 'oauth_scope' => 'events.write', 'oauth_audience' => 'https://api.example');

$test('OAuth2 client credentials (Basic client auth) + token cache', function () use ($send, $same, $oauth, $mock) {
    $oauth['oauth_scope'] = 'cache-test-' . uniqid();
    list($ok, $req, $all) = $send($oauth);
    $tokenCalls = array_values(array_filter($all, function ($r) {
        return $r['path'] === '/token';
    }));
    $same(array(true, 'Bearer tok-basic'), array($ok, $req['headers']['authorization'] ?? null), 'Authorization');
    $same('basic', $tokenCalls[0]['token_request']['via'] ?? null, 'client auth via Basic header');
    $same(array('grant_type' => 'client_credentials', 'scope' => $oauth['oauth_scope'], 'audience' => 'https://api.example'),
        $tokenCalls[0]['token_request']['form'] ?? null, 'token request form');

    $mock('DELETE');
    list($ok2, , $all2) = $send($oauth);
    $same(array(true, 0), array($ok2, count(array_filter($all2, function ($r) {
        return $r['path'] === '/token';
    }))), 'second call must reuse the cached token');
});

$test('OAuth2 client credentials (credentials in body)', function () use ($send, $same, $oauth) {
    list($ok, $req, $all) = $send(array('oauth_client_auth' => 'body', 'oauth_scope' => 'body-' . uniqid()) + $oauth);
    $same(array(true, 'Bearer tok-body'), array($ok, $req['headers']['authorization'] ?? null), 'Authorization');
    $same(array('cid', 'c:s&cret'), array($all[0]['token_request']['form']['client_id'] ?? null, $all[0]['token_request']['form']['client_secret'] ?? null), 'client credentials in body');
});

$test('OAuth2 bad secret => Failed, webhook not sent', function () use ($send, $same, $oauth) {
    list($ok, $req) = $send(array('oauth_client_secret' => 'wrong', 'oauth_scope' => 'bad-' . uniqid()) + $oauth);
    $same(array(false, null), array($ok, $req), 'no webhook request');
});

$test('mTLS: client certificate accepted', function () use ($send, $same, $tlsBase, $certDir) {
    list($ok, $req) = $send(array('url' => $tlsBase . '/echo', 'tls_cert_path' => $certDir . '/client.pem', 'tls_key_path' => $certDir . '/client.key'));
    $same(array(true, true), array($ok, $req['client_cert'] ?? null), 'ok / client cert seen by server');
});

$test('mTLS: no client certificate => Failed', function () use ($send, $same, $tlsBase) {
    list($ok) = $send(array('url' => $tlsBase . '/echo'));
    $same(false, $ok, 'must fail without certificate');
});

$test('mTLS combined with Bearer', function () use ($send, $same, $tlsBase, $certDir) {
    list($ok, $req) = $send(array('url' => $tlsBase . '/echo', 'auth_type' => 'bearer', 'auth_token' => 't',
        'tls_cert_path' => $certDir . '/client.pem', 'tls_key_path' => $certDir . '/client.key'));
    $same(array(true, 'Bearer t'), array($ok, $req['headers']['authorization'] ?? null), 'ok / Authorization');
});

// ═════════════ Errors ═════════════
echo "\nErrors\n";

$test('2xx => true (200, 201, 204)', function () use ($send, $same, $base) {
    foreach (array(200, 201, 204) as $code) {
        list($ok) = $send(array('url' => $base . '/status/' . $code));
        $same(true, $ok, "HTTP $code");
    }
});

$test('4xx / 5xx => false', function () use ($send, $same, $base) {
    foreach (array(400, 401, 404, 429, 500, 503) as $code) {
        list($ok) = $send(array('url' => $base . '/status/' . $code));
        $same(false, $ok, "HTTP $code");
    }
});

$test('redirect is not followed => false', function () use ($send, $same, $base) {
    list($ok, , $all) = $send(array('url' => $base . '/redirect'));
    $same(array(false, 1), array($ok, count($all)), 'only the first request');
});

$test('connection refused => false', function () use ($send, $same) {
    list($ok) = $send(array('url' => 'http://127.0.0.1:1/echo'));
    $same(false, $ok, 'network error');
});

$test('missing URL / non-http scheme => false, nothing sent', function () use ($send, $same) {
    foreach (array('', 'ftp://x/y', 'file:///etc/passwd', 'javascript:alert(1)') as $url) {
        list($ok, $req) = $send(array('url' => $url));
        $same(array(false, null), array($ok, $req), "url '$url'");
    }
});

// ═════════════ Credential encryption ═════════════
echo "\nCredential encryption\n";

$encrypt = function (array $params, array $stored = array()) {
    // Same path as the AOW_Actions before_save hook.
    $bean = new stdClass();
    $bean->id = '';
    $bean->action = 'MTS_Webhook';
    $bean->parameters = base64_encode(serialize($params));
    (new MTS_WebhookSecrets())->beforeSave($bean, 'before_save', array());
    return unserialize(base64_decode($bean->parameters), array('allowed_classes' => false));
};

$test('before_save encrypts every secret + header values, nothing else', function () use ($encrypt, $check, $same) {
    $plain = array('url' => 'https://x.io', 'auth_username' => 'u1', 'auth_password' => securexss('p"1'), 'auth_token' => 't',
        'api_key_value' => 'k', 'oauth_client_secret' => 'cs', 'tls_key_password' => 'kp', 'signing_secret' => 'ss',
        'header_name' => array('X-A'), 'header_value' => array('hv'));
    $enc = $encrypt($plain);
    foreach (array_merge(MTS_WebhookSecrets::SECRET_FIELDS, array('header_value')) as $field) {
        $value = $field === 'header_value' ? $enc[$field][0] : $enc[$field];
        $check(MTS_WebhookSecrets::isEncrypted($value), "$field must be encrypted");
    }
    $same(array('https://x.io', 'u1', array('X-A')), array($enc['url'], $enc['auth_username'], $enc['header_name']), 'non-secret fields untouched');
    $same('p"1', MTS_WebhookSecrets::decrypt($enc['auth_password']), 'decrypts to the original value (entity-decoded)');
    $check($enc['auth_token'] !== $encrypt($plain)['auth_token'], 'random IV: same value encrypts differently each time');
});

$test('stored ciphertext is authenticated (tampering => empty, logged)', function () use ($encrypt, $same) {
    $enc = $encrypt(array('auth_token' => 'secret-token'))['auth_token'];
    $raw = base64_decode(substr($enc, strlen(MTS_WebhookSecrets::PREFIX)));
    $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
    $same('', MTS_WebhookSecrets::decrypt(MTS_WebhookSecrets::PREFIX . base64_encode($raw)), 'tampered value');
});

$test('run_action decrypts credentials (Basic + Bearer header row + signature)', function () use ($encrypt, $send, $same) {
    $params = $encrypt(array('auth_type' => 'basic', 'auth_username' => 'u1', 'auth_password' => 'p1',
        'header_name' => array('X-Token'), 'header_value' => array('hv-1'), 'signature_type' => 'hmac', 'signing_secret' => 's1'));
    list($ok, $req) = $send($params);
    $same(array(true, 'Basic ' . base64_encode('u1:p1'), 'hv-1', 'sha256=' . hash_hmac('sha256', $req['body'], 's1')),
        array($ok, $req['headers']['authorization'] ?? null, $req['headers']['x-token'] ?? null, $req['headers']['x-hub-signature-256'] ?? null),
        'ok / Authorization / header row / signature');
});

$test('edit form never outputs a saved secret; mask keeps it on save', function () use ($encrypt, $check, $same) {
    $saved = $encrypt(array('auth_type' => 'oauth2_cc', 'oauth_client_secret' => 'TopSecret-1', 'signing_secret' => 'Sig-2',
        'header_name' => array('X-H'), 'header_value' => array('Visible-3')));
    $html = (new actionMTS_Webhook('t'))->edit_display(1, BeanFactory::newBean('Contacts'), $saved);
    $check(strpos($html, 'TopSecret-1') === false && strpos($html, 'Sig-2') === false, 'secret leaked into HTML');
    $check(substr_count($html, "value='" . MTS_WebhookSecrets::MASK . "'") === 2, 'mask expected for both saved secrets');
    $check(strpos($html, 'Visible-3') !== false, 'header values are shown (decrypted) for editing');

    // Posting the mask back keeps the stored secret; a new value replaces it; empty clears it.
    $kept = MTS_WebhookSecrets::encryptParams(array('oauth_client_secret' => MTS_WebhookSecrets::MASK, 'signing_secret' => 'New-4',
        'auth_token' => ''), $saved + array('auth_token' => MTS_WebhookSecrets::encrypt('old')));
    $same(array('TopSecret-1', 'New-4', ''), array(MTS_WebhookSecrets::decrypt($kept['oauth_client_secret']),
        MTS_WebhookSecrets::decrypt($kept['signing_secret']), $kept['auth_token']), 'kept / replaced / cleared');
});

$test('legacy plaintext config still works and is not masked', function () use ($send, $same, $check) {
    list($ok, $req) = $send(array('auth_type' => 'bearer', 'auth_token' => 'plain-legacy'));
    $same(array(true, 'Bearer plain-legacy'), array($ok, $req['headers']['authorization'] ?? null), 'plaintext token used');
    $html = (new actionMTS_Webhook('t'))->edit_display(1, BeanFactory::newBean('Contacts'), array('auth_token' => 'plain-legacy'));
    $check(strpos($html, MTS_WebhookSecrets::MASK) === false, 'no mask for unencrypted value (would be lost if hook inactive)');
});

// ═════════════ Edit form (server-side render) ═════════════
echo "\nEdit form\n";

$test('form renders all sections and reloads saved rows', function () use ($check) {
    $action = new actionMTS_Webhook('test');
    $html = $action->edit_display(4, BeanFactory::newBean('Contacts'), array(
        'url' => 'https://x.io', 'field_name' => array('last_name'), 'field_key' => array('ln'),
        'header_name' => array("X-K'ey"), 'header_value' => array('v"1'),
        'link_name' => array('accounts'), 'link_key' => array('account'),
        'link_field_name' => array(array('name')), 'link_field_key' => array(array('')),
        'auth_type' => 'bearer',
    ));
    foreach (array("data-workflow-action='mts-webhook'", 'actionMTS_Webhook.css?v=', "name='aow_actions_param[4][url]'",
                 "id='mtsWhAuth4'", "id='mtsWhRelLines4'", 'load_mtsWhFieldLine(4,"last_name","ln")',
                 'load_mtsWhHeaderLine(4,"X-K\u0027ey","v\u00221")', 'load_mtsWhRelLine(4,"accounts","account",["name"],[""])',
                 'show_mtsWhAuth(4)', 'show_mtsWhSignature(4)') as $needle) {
        $check(strpos($html, $needle) !== false, 'missing: ' . $needle);
    }
});

echo "\n" . $results['pass'] . ' passed, ' . $results['fail'] . " failed\n";
exit($results['fail'] > 0 ? 1 : 0);
