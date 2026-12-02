<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'modules/AOW_Actions/actions/actionBase.php';
require_once 'modules/AOW_WorkFlow/aow_utils.php';
require_once 'custom/modules/AOW_Actions/actions/MTS_WebhookSecrets.php';

/**
 * AOW workflow action: call an external webhook with the record data.
 *
 * Request (common webhook conventions):
 *  - Body {"type": "<event>", "timestamp": "<ISO 8601 UTC>", "data": {"module", "id", "record": {...}}}
 *    "record" holds every field only when "Send all fields" is ticked, otherwise just the chosen
 *    field rows (JSON key => field); no rows chosen = empty record (never falls back to all fields).
 *  - "relationships" (only when configured), JSON:API style, keyed by the chosen JSON key:
 *      {"<key>": {"link", "relationship", "module", "type": "one"|"many", "data": {...}|null|[{...}]}}
 *    each related record holds "id" plus the chosen fields only; "many" is capped at RELATED_LIMIT records.
 *  - Methods GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS (as n8n's HTTP Request node). payload_in chooses
 *    where the payload goes: body (default), query (URL-encoded into the query string) or none.
 *  - Headers webhook-id / webhook-timestamp (idempotency), X-Webhook-Event, plus custom header rows.
 *  - Authentication (auth_type): none | basic | digest | ntlm | bearer | api_key (header or query)
 *    | oauth2_cc (OAuth 2.0 client credentials: token fetched from the token URL, cached until expiry);
 *    optional client certificate (mTLS) with any of them.
 *  - Signature "standard" (Standard Webhooks): webhook-signature: v1,base64(HMAC-SHA256(secret, "{id}.{timestamp}.{body}")),
 *    a "whsec_<base64>" secret is base64-decoded first.
 *    Signature "hmac" (GitHub style): <header>: sha256=hex(HMAC-SHA256(secret, body)).
 * Credentials (secret fields + custom header values) are encrypted at rest by MTS_WebhookSecrets.
 * 2xx = success, anything else = failure (logged in suitecrm.log).
 *
 * Params (parallel arrays for rows, like Send Email):
 *   url, method, payload_in, content_type, event_type, send_all_fields, signature_type, signing_secret, signature_header,
 *   header_name[idx], header_value[idx], field_name[idx], field_key[idx],
 *   link_name[r], link_key[r], link_field_name[r][idx], link_field_key[r][idx],
 *   auth_type, auth_username, auth_password, auth_token, api_key_name, api_key_value, api_key_in,
 *   oauth_token_url, oauth_client_id, oauth_client_secret, oauth_scope, oauth_audience, oauth_client_auth,
 *   tls_cert_path, tls_key_path, tls_key_password
 */
class actionMTS_Webhook extends actionBase
{
    private const TIMEOUT = 10;
    private const RELATED_LIMIT = 100;

    public function __construct($id = '')
    {
        parent::__construct($id);
    }

    public function loadJS()
    {
        $js = 'custom/modules/AOW_Actions/actions/actionMTS_Webhook.js';
        return array($js . '?v=' . filemtime($js));
    }

    public function edit_display($line, ?SugarBean $bean = null, $params = array())
    {
        global $app_list_strings;

        $stored = is_array($params) ? $params : array();
        $params = $this->decodeParams($params);
        $url = isset($params['url']) ? $params['url'] : '';
        $method = isset($params['method']) ? $params['method'] : 'POST';
        $contentType = isset($params['content_type']) ? $params['content_type'] : 'application/json';
        $eventType = isset($params['event_type']) ? $params['event_type'] : '';
        $signatureType = isset($params['signature_type']) ? $params['signature_type'] : 'none';
        // A saved (encrypted) secret is never written into the page: the field shows a mask that keeps it on save.
        $secretValue = function ($key) use ($stored, $params) {
            return MTS_WebhookSecrets::isEncrypted($stored[$key] ?? '') ? MTS_WebhookSecrets::MASK : (string)($params[$key] ?? '');
        };
        $signatureHeader = isset($params['signature_header']) ? $params['signature_header'] : 'X-Hub-Signature-256';
        $module = ($bean && !empty($bean->module_dir)) ? $bean->module_dir : '';
        $name = "aow_actions_param[" . $line . "]";
        $lbl = function ($key) {
            return translate($key, 'AOW_Actions');
        };

        $css = 'custom/modules/AOW_Actions/actions/actionMTS_Webhook.css';
        $html = "<link rel='stylesheet' type='text/css' href='" . $css . '?v=' . filemtime($css) . "' />";
        // Field options reused by the JS when adding rows (like aow_email_type_list).
        $html .= '<input type="hidden" id="mts_wh_field_list' . $line . '" value="' . htmlspecialchars((string)getModuleFields($module, 'EditView', '', array(), array('email1')), ENT_QUOTES) . '">';

        $html .= '<input type="hidden" id="mts_wh_module' . $line . '" value="' . htmlspecialchars($module, ENT_QUOTES) . '">';
        $html .= '<input type="hidden" id="mts_wh_link_list' . $line . '" value="' . htmlspecialchars($bean ? $this->relationshipOptions($bean) : '', ENT_QUOTES) . '">';

        $html .= "<div class='mts-webhook' data-workflow-action='mts-webhook'"
            . " data-lbl-field='" . htmlspecialchars($lbl('LBL_MTS_WH_FIELD'), ENT_QUOTES) . "'"
            . " data-lbl-key='" . htmlspecialchars($lbl('LBL_MTS_WH_JSON_KEY'), ENT_QUOTES) . "'"
            . " data-lbl-add-field='" . htmlspecialchars($lbl('LBL_MTS_WH_ADD_FIELD'), ENT_QUOTES) . "'>";

        // Request
        $html .= "<fieldset><legend>" . $lbl('LBL_MTS_WH_SECTION_REQUEST') . "</legend><table class='mts-wh-form'>";
        $html .= "<tr><td class='mts-wh-label'><label>" . $lbl('LBL_MTS_WH_URL') . ":<span class='required'>*</span></label></td>";
        $html .= "<td><div class='mts-wh-inline'>";
        $html .= "<select class='mts-wh-method' name='" . $name . "[method]'>" . get_select_options_with_id($app_list_strings['mts_webhook_method_list'], $method) . "</select>";
        $html .= "<input type='text' class='mts-wh-grow' name='" . $name . "[url]' value='" . htmlspecialchars($url, ENT_QUOTES) . "' placeholder='https://'>";
        $html .= "</div></td></tr>";
        $html .= "<tr><td class='mts-wh-label'><label>" . $lbl('LBL_MTS_WH_CONTENT_TYPE') . ":</label></td>";
        $html .= "<td><select name='" . $name . "[content_type]'>" . get_select_options_with_id($app_list_strings['mts_webhook_content_type_list'], $contentType) . "</select></td></tr>";
        $html .= "<tr><td class='mts-wh-label'><label>" . $lbl('LBL_MTS_WH_PAYLOAD_IN') . ":</label></td>";
        $html .= "<td><select name='" . $name . "[payload_in]'>" . get_select_options_with_id($app_list_strings['mts_webhook_payload_in_list'], $params['payload_in'] ?? 'body') . "</select>";
        $html .= "<div class='mts-wh-help'>" . $lbl('LBL_MTS_WH_PAYLOAD_IN_HELP') . "</div></td></tr>";
        $html .= "<tr><td class='mts-wh-label'><label>" . $lbl('LBL_MTS_WH_EVENT_TYPE') . ":</label></td>";
        $html .= "<td><input type='text' name='" . $name . "[event_type]' value='" . htmlspecialchars($eventType, ENT_QUOTES) . "' placeholder='" . strtolower($module) . ".updated'>";
        $html .= "<div class='mts-wh-help'>" . $lbl('LBL_MTS_WH_EVENT_TYPE_HELP') . "</div></td></tr>";
        $html .= "</table></fieldset>";

        // Payload
        $checked = !empty($params['send_all_fields']) ? 'CHECKED' : '';
        $html .= "<fieldset><legend>" . $lbl('LBL_MTS_WH_SECTION_PAYLOAD') . "</legend><table class='mts-wh-form'>";
        $html .= "<tr><td class='mts-wh-label'><label for='aow_actions_param" . $line . "_send_all_fields'>" . $lbl('LBL_MTS_WH_SEND_ALL_FIELDS') . ":</label></td>";
        $html .= "<td><input type='hidden' name='" . $name . "[send_all_fields]' value='0'>";
        $html .= "<input type='checkbox' id='aow_actions_param" . $line . "_send_all_fields' name='" . $name . "[send_all_fields]' value='1' " . $checked . " onclick='show_mtsWhFields(" . $line . ");'>";
        $html .= "<div class='mts-wh-help'>" . $lbl('LBL_MTS_WH_SEND_ALL_FIELDS_HELP') . "</div></td></tr>";
        $html .= "<tr id='mtsWhFields" . $line . "'><td class='mts-wh-label'><label>" . $lbl('LBL_MTS_WH_FIELDS') . ":</label></td><td>";
        $html .= "<table class='mts-wh-rows'><thead><tr><th>" . $lbl('LBL_MTS_WH_FIELD') . "</th><th>" . $lbl('LBL_MTS_WH_JSON_KEY') . "</th><th></th></tr></thead>";
        $html .= "<tbody id='mtsWhFieldLine" . $line . "_body'></tbody></table>";
        $html .= "<button type='button' class='button' onclick='add_mtsWhFieldLine(" . $line . ")'>+ " . $lbl('LBL_MTS_WH_ADD_FIELD') . "</button>";
        $html .= "<div class='mts-wh-help'>" . $lbl('LBL_MTS_WH_FIELDS_HELP') . "</div>";
        $html .= "</td></tr>";
        $html .= "</table></fieldset>";

        // Related records
        $html .= "<fieldset><legend>" . $lbl('LBL_MTS_WH_SECTION_RELATED') . "</legend><table class='mts-wh-form'>";
        $html .= "<tr><td class='mts-wh-label'></td><td>";
        $html .= "<div id='mtsWhRelLines" . $line . "'></div>";
        $html .= "<button type='button' class='button' onclick='add_mtsWhRelLine(" . $line . ")'>+ " . $lbl('LBL_MTS_WH_ADD_RELATIONSHIP') . "</button>";
        $html .= "<div class='mts-wh-help'>" . $lbl('LBL_MTS_WH_RELATED_HELP') . "</div>";
        $html .= "</td></tr>";
        $html .= "</table></fieldset>";

        // Authentication
        $val = function ($key, $default = '') use ($params) {
            return htmlspecialchars((string)($params[$key] ?? $default), ENT_QUOTES);
        };
        $row = function ($auth, $label, $control, $help = '') use ($lbl) {
            return "<tr data-auth='" . $auth . "'><td class='mts-wh-label'><label>" . $lbl($label) . ":</label></td><td>" . $control
                . ($help !== '' ? "<div class='mts-wh-help'>" . $lbl($help) . "</div>" : '') . "</td></tr>";
        };
        $text = function ($key, $placeholder = '', $default = '') use ($name, $val) {
            return "<input type='text' name='" . $name . "[" . $key . "]' value='" . $val($key, $default) . "' placeholder='" . $placeholder . "'>";
        };
        $secretInput = function ($key) use ($name, $secretValue) {
            return "<input type='password' autocomplete='new-password' name='" . $name . "[" . $key . "]' value='" . htmlspecialchars($secretValue($key), ENT_QUOTES) . "'>";
        };
        $select = function ($key, $list, $default, $extra = '') use ($name, $params, $app_list_strings) {
            return "<select name='" . $name . "[" . $key . "]' " . $extra . ">" . get_select_options_with_id($app_list_strings[$list], $params[$key] ?? $default) . "</select>";
        };
        $html .= "<fieldset><legend>" . $lbl('LBL_MTS_WH_SECTION_AUTH') . "</legend><table class='mts-wh-form' id='mtsWhAuth" . $line . "'>";
        $html .= $row('*', 'LBL_MTS_WH_AUTH_TYPE', $select('auth_type', 'mts_webhook_auth_list', 'none', "id='aow_actions_param" . $line . "_auth_type' onchange='show_mtsWhAuth(" . $line . ");'"));
        $html .= $row('basic digest ntlm', 'LBL_MTS_WH_AUTH_USERNAME', $text('auth_username'));
        $html .= $row('basic digest ntlm', 'LBL_MTS_WH_AUTH_PASSWORD', $secretInput('auth_password'));
        $html .= $row('bearer', 'LBL_MTS_WH_AUTH_TOKEN', $secretInput('auth_token'), 'LBL_MTS_WH_AUTH_TOKEN_HELP');
        $html .= $row('api_key', 'LBL_MTS_WH_API_KEY_IN', $select('api_key_in', 'mts_webhook_api_key_in_list', 'header'));
        $html .= $row('api_key', 'LBL_MTS_WH_API_KEY_NAME', $text('api_key_name', 'X-API-Key'));
        $html .= $row('api_key', 'LBL_MTS_WH_API_KEY_VALUE', $secretInput('api_key_value'));
        $html .= $row('oauth2_cc', 'LBL_MTS_WH_OAUTH_TOKEN_URL', $text('oauth_token_url', 'https://'), 'LBL_MTS_WH_OAUTH_HELP');
        $html .= $row('oauth2_cc', 'LBL_MTS_WH_OAUTH_CLIENT_ID', $text('oauth_client_id'));
        $html .= $row('oauth2_cc', 'LBL_MTS_WH_OAUTH_CLIENT_SECRET', $secretInput('oauth_client_secret'));
        $html .= $row('oauth2_cc', 'LBL_MTS_WH_OAUTH_SCOPE', $text('oauth_scope'));
        $html .= $row('oauth2_cc', 'LBL_MTS_WH_OAUTH_AUDIENCE', $text('oauth_audience'), 'LBL_MTS_WH_OAUTH_AUDIENCE_HELP');
        $html .= $row('oauth2_cc', 'LBL_MTS_WH_OAUTH_CLIENT_AUTH', $select('oauth_client_auth', 'mts_webhook_oauth_client_auth_list', 'basic'));
        $html .= $row('*', 'LBL_MTS_WH_TLS_CERT', $text('tls_cert_path', '/path/to/client.pem'), 'LBL_MTS_WH_TLS_HELP');
        $html .= $row('*', 'LBL_MTS_WH_TLS_KEY', $text('tls_key_path', '/path/to/client.key'));
        $html .= $row('*', 'LBL_MTS_WH_TLS_KEY_PASSWORD', $secretInput('tls_key_password'));
        $html .= "</table></fieldset>";

        // Headers
        $html .= "<fieldset><legend>" . $lbl('LBL_MTS_WH_HEADERS') . "</legend><table class='mts-wh-form'>";
        $html .= "<tr><td class='mts-wh-label'></td><td>";
        $html .= "<table class='mts-wh-rows'><thead><tr><th>" . $lbl('LBL_MTS_WH_HEADER_NAME') . "</th><th>" . $lbl('LBL_MTS_WH_HEADER_VALUE') . "</th><th></th></tr></thead>";
        $html .= "<tbody id='mtsWhHeaderLine" . $line . "_body'></tbody></table>";
        $html .= "<button type='button' class='button' onclick='add_mtsWhHeaderLine(" . $line . ")'>+ " . $lbl('LBL_MTS_WH_ADD_HEADER') . "</button>";
        $html .= "<div class='mts-wh-help'>" . $lbl('LBL_MTS_WH_HEADERS_HELP') . "</div>";
        $html .= "</td></tr>";
        $html .= "</table></fieldset>";

        // Signature
        $html .= "<fieldset><legend>" . $lbl('LBL_MTS_WH_SIGNATURE') . "</legend><table class='mts-wh-form'>";
        $html .= "<tr><td class='mts-wh-label'><label>" . $lbl('LBL_MTS_WH_SIGNATURE_TYPE') . ":</label></td>";
        $html .= "<td><select name='" . $name . "[signature_type]' id='aow_actions_param" . $line . "_signature_type' onchange='show_mtsWhSignature(" . $line . ");'>" . get_select_options_with_id($app_list_strings['mts_webhook_signature_list'], $signatureType) . "</select></td></tr>";
        $html .= "<tr id='mtsWhSecret" . $line . "'><td class='mts-wh-label'><label>" . $lbl('LBL_MTS_WH_SECRET') . ":</label></td>";
        $html .= "<td><input type='password' autocomplete='new-password' name='" . $name . "[signing_secret]' value='" . htmlspecialchars($secretValue('signing_secret'), ENT_QUOTES) . "'></td></tr>";
        $html .= "<tr id='mtsWhSigHeader" . $line . "'><td class='mts-wh-label'><label>" . $lbl('LBL_MTS_WH_SIGNATURE_HEADER') . ":</label></td>";
        $html .= "<td><input type='text' name='" . $name . "[signature_header]' value='" . htmlspecialchars($signatureHeader, ENT_QUOTES) . "'></td></tr>";
        $html .= "</table></fieldset>";

        $html .= "</div>";

        // Prepopulate saved rows (mirrors actionSendEmail).
        $html .= "<script id='aow_script" . $line . "'>";
        if (isset($params['field_name']) && is_array($params['field_name'])) {
            foreach ($params['field_name'] as $key => $field) {
                $html .= "load_mtsWhFieldLine(" . $line . "," . $this->jsString($field) . "," . $this->jsString($params['field_key'][$key] ?? '') . ");";
            }
        }
        if (isset($params['header_name']) && is_array($params['header_name'])) {
            foreach ($params['header_name'] as $key => $headerName) {
                $html .= "load_mtsWhHeaderLine(" . $line . "," . $this->jsString($headerName) . "," . $this->jsString($params['header_value'][$key] ?? '') . ");";
            }
        }
        if (isset($params['link_name']) && is_array($params['link_name'])) {
            foreach ($params['link_name'] as $r => $link) {
                $names = (isset($params['link_field_name'][$r]) && is_array($params['link_field_name'][$r])) ? array_values($params['link_field_name'][$r]) : array();
                $keys = array();
                foreach (array_keys($params['link_field_name'][$r] ?? array()) as $f) {
                    $keys[] = (string)($params['link_field_key'][$r][$f] ?? '');
                }
                $html .= "load_mtsWhRelLine(" . $line . "," . $this->jsString($link) . "," . $this->jsString($params['link_key'][$r] ?? '')
                    . "," . $this->jsArray($names) . "," . $this->jsArray($keys) . ");";
            }
        }
        $html .= "show_mtsWhFields(" . $line . ");";
        $html .= "show_mtsWhAuth(" . $line . ");";
        $html .= "show_mtsWhSignature(" . $line . ");";
        $html .= "</script>";

        return $html;
    }

    public function run_action(SugarBean $bean, $params = array(), $in_save = false)
    {
        $params = $this->decodeParams($params);
        $url = trim($params['url'] ?? '');
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (empty($bean->id) || ($scheme !== 'http' && $scheme !== 'https')) {
            $GLOBALS['log']->error('MTS_Webhook: missing or invalid URL (http/https only): ' . $url);
            return false;
        }
        $method = in_array($params['method'] ?? '', array('GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'), true) ? $params['method'] : 'POST';
        $payloadIn = in_array($params['payload_in'] ?? '', array('query', 'none'), true) ? $params['payload_in'] : 'body';
        $contentType = ($params['content_type'] ?? '') === 'application/x-www-form-urlencoded' ? 'application/x-www-form-urlencoded' : 'application/json';

        // Event: explicit type, or <module>.created / <module>.updated
        $event = trim($params['event_type'] ?? '');
        if ($event === '') {
            $event = strtolower($bean->module_dir) . '.' . (($in_save && empty($bean->fetched_row)) ? 'created' : 'updated');
        }

        $webhookId = 'msg_' . str_replace('-', '', create_guid());
        $time = time();
        $payload = array(
            'type' => $event,
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $time),
            'data' => array(
                'module' => $bean->module_dir,
                'id' => $bean->id,
                'record' => $this->recordData($bean, $params),
            ),
        );
        $relationships = $this->relatedData($bean, $params);
        if (!empty($relationships)) {
            $payload['data']['relationships'] = $relationships;
        }
        if ($contentType === 'application/json') {
            if (empty($payload['data']['record'])) {
                $payload['data']['record'] = new stdClass(); // {} not []
            }
            foreach ($relationships as $key => $relationship) {
                if (is_array($relationship['data']) && $relationship['type'] === 'one' && empty($relationship['data'])) {
                    $payload['data']['relationships'][$key]['data'] = null;
                }
            }
            $body = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        } else {
            $body = http_build_query($payload);
        }
        if ($payloadIn === 'query') {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($payload);
            $body = '';
        } elseif ($payloadIn === 'none' || $method === 'HEAD') {
            $body = ''; // HEAD requests carry no body (use "Query string" to send data with HEAD)
        }

        $headers = array(
            'User-Agent' => 'SuiteCRM-Webhook/1.0',
            'webhook-id' => $webhookId,
            'webhook-timestamp' => (string)$time,
            'X-Webhook-Event' => $event,
        );
        if ($body !== '') {
            $headers['Content-Type'] = $contentType;
        }
        $secret = $params['signing_secret'] ?? '';
        $signatureType = $params['signature_type'] ?? 'none';
        if ($secret !== '' && $signatureType === 'standard') {
            $key = $secret;
            if (strpos($secret, 'whsec_') === 0 && ($decoded = base64_decode(substr($secret, 6), true)) !== false) {
                $key = $decoded;
            }
            $headers['webhook-signature'] = 'v1,' . base64_encode(hash_hmac('sha256', $webhookId . '.' . $time . '.' . $body, $key, true));
        } elseif ($secret !== '' && $signatureType === 'hmac') {
            $headerName = trim($params['signature_header'] ?? '') !== '' ? trim($params['signature_header']) : 'X-Hub-Signature-256';
            $headers[$headerName] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }
        $logUrl = explode('?', $url, 2)[0]; // no query in logs (API key / payload)
        $curlAuth = array();
        if (!$this->applyAuth($params, $url, $headers, $curlAuth)) {
            return false;
        }
        if (isset($params['header_name']) && is_array($params['header_name'])) {
            foreach ($params['header_name'] as $key => $name) {
                $name = trim((string)$name);
                if ($name !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $name)) {
                    $headers[$name] = str_replace(array("\r", "\n"), '', trim((string)($params['header_value'][$key] ?? '')));
                }
            }
        }
        $headerLines = array();
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
            CURLOPT_TIMEOUT => self::TIMEOUT,
        ) + $curlAuth);
        if ($body !== '' || in_array($method, array('POST', 'PUT', 'PATCH'), true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body); // empty POST/PUT/PATCH still sends Content-Length: 0
        }
        if ($method === 'HEAD') {
            curl_setopt($ch, CURLOPT_NOBODY, true); // a HEAD response has no body to wait for
        }
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        $tag = 'MTS_Webhook: ' . $method . ' ' . $logUrl . ' [' . $webhookId . ', ' . $event . ']';
        if ($response === false) {
            $GLOBALS['log']->error($tag . ' failed: ' . $error);
            return false;
        }
        if ($status < 200 || $status >= 300) {
            $GLOBALS['log']->error($tag . ' HTTP ' . $status . ': ' . mb_substr(trim((string)$response), 0, 500));
            return false;
        }
        $GLOBALS['log']->info($tag . ' HTTP ' . $status);
        return true;
    }

    /**
     * Apply the chosen authentication: adds headers / query parameter / cURL options.
     * Returns false (and logs) when a required token cannot be obtained.
     */
    private function applyAuth(array $params, &$url, array &$headers, array &$curlAuth)
    {
        $type = $params['auth_type'] ?? 'none';
        $user = (string)($params['auth_username'] ?? '');
        $pass = (string)($params['auth_password'] ?? '');

        switch ($type) {
            case 'basic':
            case 'digest':
            case 'ntlm':
                $modes = array('basic' => CURLAUTH_BASIC, 'digest' => CURLAUTH_DIGEST, 'ntlm' => CURLAUTH_NTLM);
                $curlAuth[CURLOPT_HTTPAUTH] = $modes[$type];
                $curlAuth[CURLOPT_USERPWD] = $user . ':' . $pass;
                break;
            case 'bearer':
                if (trim((string)($params['auth_token'] ?? '')) !== '') {
                    $headers['Authorization'] = 'Bearer ' . trim($params['auth_token']);
                }
                break;
            case 'api_key':
                $name = trim((string)($params['api_key_name'] ?? ''));
                $value = trim((string)($params['api_key_value'] ?? ''));
                if ($name === '') {
                    break;
                }
                if (($params['api_key_in'] ?? 'header') === 'query') {
                    $url .= (strpos($url, '?') === false ? '?' : '&') . rawurlencode($name) . '=' . rawurlencode($value);
                } elseif (preg_match('/^[A-Za-z0-9_-]+$/', $name)) {
                    $headers[$name] = str_replace(array("\r", "\n"), '', $value);
                }
                break;
            case 'oauth2_cc':
                $token = $this->oauthToken($params);
                if ($token === '') {
                    return false;
                }
                $headers['Authorization'] = 'Bearer ' . $token;
                break;
        }

        // Client certificate (mTLS), combinable with any type above.
        $cert = trim((string)($params['tls_cert_path'] ?? ''));
        if ($cert !== '') {
            $curlAuth[CURLOPT_SSLCERT] = $cert;
            $key = trim((string)($params['tls_key_path'] ?? ''));
            if ($key !== '') {
                $curlAuth[CURLOPT_SSLKEY] = $key;
            }
            if (($params['tls_key_password'] ?? '') !== '') {
                $curlAuth[CURLOPT_KEYPASSWD] = $params['tls_key_password'];
            }
        }
        return true;
    }

    /**
     * OAuth 2.0 client credentials grant (RFC 6749 4.4). The access token is cached
     * (SugarCache) until shortly before it expires.
     */
    private function oauthToken(array $params)
    {
        $tokenUrl = trim((string)($params['oauth_token_url'] ?? ''));
        $clientId = (string)($params['oauth_client_id'] ?? '');
        $clientSecret = (string)($params['oauth_client_secret'] ?? '');
        $scope = trim((string)($params['oauth_scope'] ?? ''));
        $audience = trim((string)($params['oauth_audience'] ?? ''));
        $scheme = strtolower((string)parse_url($tokenUrl, PHP_URL_SCHEME));
        if (($scheme !== 'http' && $scheme !== 'https') || $clientId === '') {
            $GLOBALS['log']->error('MTS_Webhook: OAuth 2.0 token URL / client ID missing');
            return '';
        }

        $cacheKey = 'mts_webhook_oauth_' . md5($tokenUrl . '|' . $clientId . '|' . $clientSecret . '|' . $scope . '|' . $audience);
        $cached = sugar_cache_retrieve($cacheKey);
        if (!empty($cached)) {
            return (string)$cached;
        }

        $form = array('grant_type' => 'client_credentials');
        if ($scope !== '') {
            $form['scope'] = $scope;
        }
        if ($audience !== '') {
            $form['audience'] = $audience;
        }
        $headers = array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json');
        if (($params['oauth_client_auth'] ?? 'basic') === 'body') {
            $form['client_id'] = $clientId;
            $form['client_secret'] = $clientSecret;
        } else {
            $headers[] = 'Authorization: Basic ' . base64_encode(rawurlencode($clientId) . ':' . rawurlencode($clientSecret));
        }

        $ch = curl_init($tokenUrl);
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($form),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
            CURLOPT_TIMEOUT => self::TIMEOUT,
        ));
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        $data = is_string($response) ? json_decode($response, true) : null;
        if ($status < 200 || $status >= 300 || empty($data['access_token'])) {
            $GLOBALS['log']->error('MTS_Webhook: OAuth 2.0 token request to ' . $tokenUrl . ' failed (HTTP ' . $status . ') '
                . ($error !== '' ? $error : mb_substr(trim((string)$response), 0, 300)));
            return '';
        }
        $ttl = isset($data['expires_in']) ? (int)$data['expires_in'] - 60 : 0;
        if ($ttl > 0) {
            sugar_cache_put($cacheKey, (string)$data['access_token'], $ttl);
        }
        return (string)$data['access_token'];
    }

    /**
     * Every field only when "Send all fields" is ticked, otherwise just the chosen
     * field rows (JSON key => value); nothing chosen = no record fields are sent.
     * Relate fields are sent as {"id", "name"}; dates as ISO 8601.
     */
    private function recordData(SugarBean $bean, array $params)
    {
        $map = array();
        if (empty($params['send_all_fields'])) {
            $fields = (isset($params['field_name']) && is_array($params['field_name'])) ? $params['field_name'] : array();
            foreach ($fields as $key => $field) {
                if ($field === '' || !isset($bean->field_defs[$field])) {
                    continue;
                }
                $jsonKey = trim((string)($params['field_key'][$key] ?? ''));
                $map[$jsonKey !== '' ? $jsonKey : $field] = $field;
            }
        } else {
            foreach ($bean->field_defs as $field => $def) {
                $type = $def['type'] ?? '';
                if ($type === 'link' || $type === 'password' || $type === 'relate') {
                    continue;
                }
                if (($def['source'] ?? '') === 'non-db' && $field !== 'email1') {
                    continue;
                }
                $map[$field] = $field;
            }
        }

        $data = array();
        foreach ($map as $jsonKey => $field) {
            $data[$jsonKey] = $this->fieldValue($bean, $field);
        }
        return $data;
    }

    /**
     * Related records per configured relationship (link field), with "id" plus the chosen fields.
     */
    private function relatedData(SugarBean $bean, array $params)
    {
        $result = array();
        $links = (isset($params['link_name']) && is_array($params['link_name'])) ? $params['link_name'] : array();
        foreach ($links as $r => $link) {
            if ($link === '' || !isset($bean->field_defs[$link]) || ($bean->field_defs[$link]['type'] ?? '') !== 'link'
                || !$bean->load_relationship($link)) {
                continue;
            }
            $jsonKey = trim((string)($params['link_key'][$r] ?? ''));
            $jsonKey = $jsonKey !== '' ? $jsonKey : $link;

            $fields = array();
            $names = (isset($params['link_field_name'][$r]) && is_array($params['link_field_name'][$r])) ? $params['link_field_name'][$r] : array();
            foreach ($names as $f => $field) {
                if ($field === '') {
                    continue;
                }
                $key = trim((string)($params['link_field_key'][$r][$f] ?? ''));
                $fields[$key !== '' ? $key : $field] = $field;
            }

            $type = $bean->$link->getType() === 'one' ? 'one' : 'many';
            $records = array();
            foreach ($bean->$link->getBeans(array('limit' => $type === 'one' ? 1 : self::RELATED_LIMIT)) as $related) {
                $item = array('id' => $related->id);
                foreach ($fields as $key => $field) {
                    if (isset($related->field_defs[$field])) {
                        $item[$key] = $this->fieldValue($related, $field);
                    }
                }
                $records[] = $item;
            }

            $result[$jsonKey] = array(
                'link' => $link,
                'relationship' => (string)($bean->field_defs[$link]['relationship'] ?? ''),
                'module' => (string)$bean->$link->getRelatedModuleName(),
                'type' => $type,
                'data' => $type === 'one' ? ($records ? $records[0] : array()) : $records,
            );
        }
        return $result;
    }

    /**
     * One field as a JSON value: relate => {"id", "name"}, dates => ISO 8601, others raw.
     */
    private function fieldValue(SugarBean $bean, $field)
    {
        $def = $bean->field_defs[$field];
        $type = $def['type'] ?? '';
        if ($type === 'relate' && !empty($def['id_name'])) {
            $idName = $def['id_name'];
            return array(
                'id' => (isset($bean->$idName) && $bean->$idName !== '') ? $bean->$idName : null,
                'name' => (isset($bean->$field) && $bean->$field !== '') ? $bean->$field : null,
            );
        }
        $value = (isset($bean->$field) && $bean->$field !== '') ? $bean->$field : null;
        if ($value !== null && in_array($type, array('datetime', 'datetimecombo', 'date'), true)) {
            $value = $this->isoDate((string)$value, $type === 'date');
        }
        return $value;
    }

    /**
     * Link fields of the module as "<Related module> : <label>" options.
     */
    private function relationshipOptions(SugarBean $bean)
    {
        global $app_list_strings;
        $options = array('' => $GLOBALS['app_strings']['LBL_NONE']);
        $sorted = array();
        foreach ($bean->get_linked_fields() as $link => $def) {
            $relModule = !empty($def['module']) ? $def['module'] : ($bean->load_relationship($link) ? $bean->$link->getRelatedModuleName() : '');
            if ($relModule === '') {
                continue;
            }
            $relLabel = isset($app_list_strings['moduleList'][$relModule]) ? $app_list_strings['moduleList'][$relModule] : $relModule;
            $label = !empty($def['vname']) ? rtrim(translate($def['vname'], $bean->module_dir), ':') : $link;
            $sorted[$link] = $relLabel . ' : ' . $label;
        }
        asort($sorted);
        return get_select_options_with_id($options + $sorted, '');
    }

    /**
     * Bean dates may hold user format (after retrieve) or DB format (UTC);
     * webhooks send ISO 8601 (datetime in UTC).
     */
    private function isoDate($value, $dateOnly)
    {
        global $timedate, $current_user;
        if ($dateOnly) {
            $dt = $timedate->fromDbDate($value) ?: $timedate->fromUserDate($value, false, $current_user);
            return $dt ? $dt->format('Y-m-d') : $value;
        }
        $dt = $timedate->fromDb($value) ?: $timedate->fromUser($value, $current_user);
        return $dt ? $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') : $value;
    }

    /**
     * Undo the HTML-entity encoding SuiteCRM applies to posted values and decrypt stored credentials.
     */
    private function decodeParams($params)
    {
        if (!is_array($params)) {
            return array();
        }
        array_walk_recursive($params, function (&$value) {
            if (is_string($value)) {
                $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        });
        return MTS_WebhookSecrets::decryptParams($params);
    }

    private function jsString($value)
    {
        return json_encode((string)$value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    }

    private function jsArray(array $values)
    {
        return json_encode(array_map('strval', array_values($values)), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    }
}
