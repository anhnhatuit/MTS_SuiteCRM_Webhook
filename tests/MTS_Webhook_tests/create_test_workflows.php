<?php
/**
 * Creates a set of AOW workflows that exercise the "Call Webhook" action against a real receiver (e.g. n8n).
 *
 * Every workflow: module Contacts, run "Only On Save", all records, repeated runs allowed,
 * condition Last Name = "Webhook Test" (so only the test contact triggers them).
 * Saved through the real AOW save_lines() with the same (securexss-encoded) POST data the edit form sends.
 * Re-running the script deletes the previous "[MTS Webhook Test]" workflows first.
 *
 * Usage (from public/legacy):
 *   php custom/modules/AOW_Actions/actions/MTS_Webhook_tests/create_test_workflows.php --url=https://<n8n-host>/webhook [--inactive]
 * The n8n side is n8n_suitecrm_webhook_test.json (endpoints /suitecrm-mts/..., one per authentication type).
 *   php custom/modules/AOW_Actions/actions/MTS_Webhook_tests/create_test_workflows.php --delete
 */
if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}

$options = getopt('', array('url:', 'inactive', 'delete'));
if (empty($options['url']) && !isset($options['delete'])) {
    fwrite(STDERR, "Usage: --url=https://<n8n-host>/webhook [--inactive] | --delete\n");
    exit(1);
}

define('sugarEntry', true);
chdir(realpath(__DIR__ . '/../../../../..'));
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/index.php';
require_once 'include/entryPoint.php';
$GLOBALS['current_user'] = BeanFactory::getBean('Users', '1');

const PREFIX = '[MTS Webhook Test]';
const TEST_LAST_NAME = 'Webhook Test';

// Remove the previous set.
$db = DBManagerFactory::getInstance();
$result = $db->query("SELECT id FROM aow_workflow WHERE deleted = 0 AND name LIKE " . $db->quoted(PREFIX . '%'));
$removed = 0;
while ($row = $db->fetchByAssoc($result)) {
    $old = BeanFactory::getBean('AOW_WorkFlow', $row['id']);
    $old->mark_deleted($old->id);
    $removed++;
}
echo "Removed $removed previous test workflow(s).\n";
if (isset($options['delete'])) {
    exit(0);
}

$base = rtrim($options['url'], '/');
$endpoint = function ($path, $case) use ($base) {
    return $base . '/suitecrm-mts/' . $path . '?case=' . $case;
};

// Credentials / secrets shared with n8n_suitecrm_webhook_test.json and n8n_check_request.js.
$basic = array('auth_type' => 'basic', 'auth_username' => 'crm', 'auth_password' => 'test-pass');
$jwtSecret = 'mts-jwt-test-secret-2026';
$b64url = function ($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
};
$jwtBody = $b64url('{"alg":"HS256","typ":"JWT"}') . '.' . $b64url(json_encode(array('iss' => 'suitecrm', 'sub' => 'mts-webhook-test', 'iat' => time(), 'exp' => time() + 5 * 365 * 86400)));
$jwt = $jwtBody . '.' . $b64url(hash_hmac('sha256', $jwtBody, $jwtSecret, true));
$lastName = array('field_name' => array('last_name'), 'field_key' => array('lastName'));

// case id => [endpoint path, description, action params]
$cases = array(
    '01-basic-post-fields' => array('basic', 'Basic auth, POST JSON, chosen fields + JSON keys', $basic + array(
        'method' => 'POST', 'content_type' => 'application/json',
        'field_name' => array('first_name', 'last_name', 'email1', 'phone_mobile', 'account_name', 'date_entered'),
        'field_key' => array('firstName', 'lastName', 'email', 'mobile', 'account', 'createdAt'),
    )),
    '02-basic-get-query' => array('basic', 'Basic auth, GET, payload in query string', $basic + array(
        'method' => 'GET', 'payload_in' => 'query',
        'field_name' => array('first_name', 'last_name'), 'field_key' => array('firstName', 'lastName'),
    )),
    '03-basic-put-form-hmac' => array('basic', 'Basic auth, PUT form-urlencoded, HMAC signature', $basic + $lastName + array(
        'method' => 'PUT', 'content_type' => 'application/x-www-form-urlencoded',
        'signature_type' => 'hmac', 'signing_secret' => 'hmac-test-secret', 'signature_header' => 'X-Hub-Signature-256',
    )),
    '04-basic-patch-all-fields' => array('basic', 'Basic auth, PATCH JSON, send all fields', $basic + array(
        'method' => 'PATCH', 'content_type' => 'application/json', 'send_all_fields' => '1',
    )),
    '05-basic-delete-event' => array('basic', 'Basic auth, DELETE JSON, custom event type', $basic + $lastName + array(
        'method' => 'DELETE', 'content_type' => 'application/json', 'event_type' => 'contact.removed',
    )),
    '06-basic-head-query' => array('basic', 'Basic auth, HEAD, payload in query string', $basic + $lastName + array(
        'method' => 'HEAD', 'payload_in' => 'query',
    )),
    '07-apikey-relationships-signed' => array('api-key', 'API key header, relationships + Standard Webhooks signature', array(
        'method' => 'POST', 'content_type' => 'application/json',
        'auth_type' => 'api_key', 'api_key_in' => 'header', 'api_key_name' => 'X-API-Key', 'api_key_value' => 'test-api-key-123',
        'link_name' => array('accounts', 'opportunities'), 'link_key' => array('account', 'opportunities'),
        'link_field_name' => array(array('name', 'industry', 'billing_address_city'), array('name', 'amount', 'sales_stage', 'date_closed')),
        'link_field_key' => array(array('name', 'industry', 'city'), array('title', 'amount', 'stage', 'closeDate')),
        'signature_type' => 'standard', 'signing_secret' => 'whsec_' . base64_encode('mts-n8n-test-secret-2026'),
    ) + $lastName),
    '08-bearer' => array('bearer', 'Bearer token', $lastName + array(
        'method' => 'POST', 'auth_type' => 'bearer', 'auth_token' => 'test-bearer-token',
    )),
    '09-jwt' => array('jwt', 'JWT (HS256) as Bearer token, verified by n8n', $lastName + array(
        'method' => 'POST', 'auth_type' => 'bearer', 'auth_token' => $jwt,
    )),
    '10-oauth2-client-credentials' => array('oauth/hook', 'OAuth 2.0 client credentials (token from n8n token endpoint)', $lastName + array(
        'method' => 'POST', 'auth_type' => 'oauth2_cc', 'oauth_token_url' => $base . '/suitecrm-mts/oauth/token',
        'oauth_client_id' => 'suitecrm-client', 'oauth_client_secret' => 'client-secret-123', 'oauth_scope' => 'crm.events',
        'oauth_client_auth' => 'basic',
    )),
    '11-apikey-query' => array('query', 'API key in query string', $lastName + array(
        'method' => 'POST', 'auth_type' => 'api_key', 'api_key_in' => 'query', 'api_key_name' => 'api_key', 'api_key_value' => 'test-api-key-123',
    )),
    '12-negative-wrong-password' => array('basic', 'NEGATIVE: wrong Basic password, n8n must reject (expect Failed)', $lastName + array(
        'method' => 'POST', 'auth_type' => 'basic', 'auth_username' => 'crm', 'auth_password' => 'wrong-password',
    )),
    '13-negative-no-token' => array('bearer', 'NEGATIVE: no credentials, n8n must reject (expect Failed)', $lastName + array(
        'method' => 'POST',
    )),
);

$secureRecursive = function ($value) use (&$secureRecursive) {
    return is_array($value) ? array_map($secureRecursive, $value) : securexss((string)$value);
};

foreach ($cases as $case => $definition) {
    list($path, $description, $params) = $definition;
    $params = array('url' => $endpoint($path, $case)) + $params;
    $params['header_name'] = array('X-Test-Case');
    $params['header_value'] = array($case);

    // Credentials are stored encrypted (the AOW_Actions before_save hook does the same once active).
    require_once 'custom/modules/AOW_Actions/actions/MTS_WebhookSecrets.php';
    $params = MTS_WebhookSecrets::encryptParams($params, array());

    // Same shape as the workflow edit form POST, encoded like SuiteCRM's clean_incoming_data().
    $post = $secureRecursive(array(
        'aow_conditions_field' => array('last_name'),
        'aow_conditions_operator' => array('Equal_To'),
        'aow_conditions_value_type' => array('Value'),
        'aow_conditions_value' => array(TEST_LAST_NAME),
        'aow_conditions_condition_operator' => array('AND'),
        'aow_conditions_deleted' => array('0'),
        'aow_actions_action' => array('MTS_Webhook'),
        'aow_actions_name' => array('Call n8n ' . $case),
        'aow_actions_deleted' => array('0'),
        'aow_actions_param' => array($params),
    ));
    $post['aow_conditions_module_path'] = array(array('Contacts'));
    $_POST = $post;
    $_REQUEST['flow_module'] = 'Contacts';

    $workflow = BeanFactory::newBean('AOW_WorkFlow');
    $workflow->name = PREFIX . ' ' . $case;
    $workflow->description = $description . "\nTriggered by saving a Contact with Last Name = \"" . TEST_LAST_NAME . "\".";
    $workflow->flow_module = 'Contacts';
    $workflow->status = isset($options['inactive']) ? 'Inactive' : 'Active';
    $workflow->run_when = 'On_Save';
    $workflow->flow_run_on = 'All_Records';
    $workflow->multiple_runs = 1;
    $workflow->assigned_user_id = '1';
    $workflow->save();

    $actions = (int)$db->getOne("SELECT COUNT(*) FROM aow_actions WHERE deleted = 0 AND aow_workflow_id = " . $db->quoted($workflow->id));
    $conditions = (int)$db->getOne("SELECT COUNT(*) FROM aow_conditions WHERE deleted = 0 AND aow_workflow_id = " . $db->quoted($workflow->id));
    printf("  %-50s %s  actions=%d conditions=%d  %s\n", $workflow->name, $workflow->status, $actions, $conditions, $description);
}
$_POST = array();

echo "\nTrigger: save (create or edit) a Contact with Last Name = \"" . TEST_LAST_NAME . "\".\n";
