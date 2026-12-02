<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

// Dropdowns for the "Call Webhook" workflow action (like aow_email_type_list).
$app_list_strings['mts_webhook_method_list'] = array(
    'GET' => 'GET',
    'POST' => 'POST',
    'PUT' => 'PUT',
    'PATCH' => 'PATCH',
    'DELETE' => 'DELETE',
    'HEAD' => 'HEAD',
    'OPTIONS' => 'OPTIONS',
);
$app_list_strings['mts_webhook_content_type_list'] = array(
    'application/json' => 'JSON (application/json)',
    'application/x-www-form-urlencoded' => 'Form (application/x-www-form-urlencoded)',
);
$app_list_strings['mts_webhook_signature_list'] = array(
    'none' => 'None',
    'standard' => 'Standard Webhooks (webhook-signature)',
    'hmac' => 'HMAC-SHA256 header (sha256=...)',
);
$app_list_strings['mts_webhook_auth_list'] = array(
    'none' => 'None',
    'basic' => 'Basic Auth',
    'digest' => 'Digest Auth',
    'ntlm' => 'NTLM',
    'bearer' => 'Bearer Token (JWT)',
    'api_key' => 'API Key',
    'oauth2_cc' => 'OAuth 2.0 Client Credentials',
);
$app_list_strings['mts_webhook_api_key_in_list'] = array(
    'header' => 'Header',
    'query' => 'Query parameter',
);
$app_list_strings['mts_webhook_oauth_client_auth_list'] = array(
    'basic' => 'Send as Basic Auth header',
    'body' => 'Send in request body',
);
$app_list_strings['mts_webhook_payload_in_list'] = array(
    'body' => 'Body',
    'query' => 'Query string',
    'none' => 'None (no data)',
);
