<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

// Action-type label (convention: LBL_ + strtoupper(action name)).
$mod_strings['LBL_MTS_WEBHOOK'] = 'Call Webhook';
$mod_strings['LBL_MTS_WH_SECTION_REQUEST'] = 'Request';
$mod_strings['LBL_MTS_WH_SECTION_PAYLOAD'] = 'Payload';
$mod_strings['LBL_MTS_WH_URL'] = 'Endpoint URL';
$mod_strings['LBL_MTS_WH_METHOD'] = 'HTTP Method';
$mod_strings['LBL_MTS_WH_CONTENT_TYPE'] = 'Content Type';
$mod_strings['LBL_MTS_WH_EVENT_TYPE'] = 'Event Type';
$mod_strings['LBL_MTS_WH_EVENT_TYPE_HELP'] = 'Sent as "type" in the body and the X-Webhook-Event header. Leave empty for module.created / module.updated.';
$mod_strings['LBL_MTS_WH_SEND_ALL_FIELDS'] = 'Send all fields';
$mod_strings['LBL_MTS_WH_SEND_ALL_FIELDS_HELP'] = 'Sends every field of the record. Only enable for trusted endpoints.';
$mod_strings['LBL_MTS_WH_FIELDS'] = 'Fields';
$mod_strings['LBL_MTS_WH_FIELD'] = 'Field';
$mod_strings['LBL_MTS_WH_JSON_KEY'] = 'JSON key';
$mod_strings['LBL_MTS_WH_ADD_FIELD'] = 'Add field';
$mod_strings['LBL_MTS_WH_FIELDS_HELP'] = 'Only the fields listed here are sent.';
$mod_strings['LBL_MTS_WH_HEADERS'] = 'Headers';
$mod_strings['LBL_MTS_WH_HEADER_NAME'] = 'Name';
$mod_strings['LBL_MTS_WH_HEADER_VALUE'] = 'Value';
$mod_strings['LBL_MTS_WH_ADD_HEADER'] = 'Add header';
$mod_strings['LBL_MTS_WH_HEADERS_HELP'] = 'E.g. Authorization: Bearer TOKEN, X-API-Key: KEY.';
$mod_strings['LBL_MTS_WH_SIGNATURE'] = 'Signature';
$mod_strings['LBL_MTS_WH_SIGNATURE_TYPE'] = 'Type';
$mod_strings['LBL_MTS_WH_SECRET'] = 'Signing Secret';
$mod_strings['LBL_MTS_WH_SIGNATURE_HEADER'] = 'Signature Header';
$mod_strings['LBL_MTS_WH_SECTION_RELATED'] = 'Related Records';
$mod_strings['LBL_MTS_WH_ADD_RELATIONSHIP'] = 'Add relationship';
$mod_strings['LBL_MTS_WH_RELATED_HELP'] = 'Sent under "relationships" with the relationship name, module and type (one / many). Each related record contains its id plus the fields listed. At most 100 records per relationship.';
$mod_strings['LBL_MTS_WH_SECTION_AUTH'] = 'Authentication';
$mod_strings['LBL_MTS_WH_AUTH_TYPE'] = 'Type';
$mod_strings['LBL_MTS_WH_AUTH_USERNAME'] = 'Username';
$mod_strings['LBL_MTS_WH_AUTH_PASSWORD'] = 'Password';
$mod_strings['LBL_MTS_WH_AUTH_TOKEN'] = 'Token';
$mod_strings['LBL_MTS_WH_AUTH_TOKEN_HELP'] = 'Sent as "Authorization: Bearer ..." (static token or JWT).';
$mod_strings['LBL_MTS_WH_API_KEY_IN'] = 'Send in';
$mod_strings['LBL_MTS_WH_API_KEY_NAME'] = 'Key name';
$mod_strings['LBL_MTS_WH_API_KEY_VALUE'] = 'Key value';
$mod_strings['LBL_MTS_WH_OAUTH_TOKEN_URL'] = 'Token URL';
$mod_strings['LBL_MTS_WH_OAUTH_HELP'] = 'The access token is requested with grant_type=client_credentials, cached until it expires and sent as a Bearer token.';
$mod_strings['LBL_MTS_WH_OAUTH_CLIENT_ID'] = 'Client ID';
$mod_strings['LBL_MTS_WH_OAUTH_CLIENT_SECRET'] = 'Client Secret';
$mod_strings['LBL_MTS_WH_OAUTH_SCOPE'] = 'Scope';
$mod_strings['LBL_MTS_WH_OAUTH_AUDIENCE'] = 'Audience';
$mod_strings['LBL_MTS_WH_OAUTH_AUDIENCE_HELP'] = 'Optional, required by some providers (e.g. Auth0).';
$mod_strings['LBL_MTS_WH_OAUTH_CLIENT_AUTH'] = 'Client authentication';
$mod_strings['LBL_MTS_WH_TLS_CERT'] = 'Client certificate';
$mod_strings['LBL_MTS_WH_TLS_HELP'] = 'Optional mTLS: path of the PEM certificate file on the CRM server. Works with any type above.';
$mod_strings['LBL_MTS_WH_TLS_KEY'] = 'Private key';
$mod_strings['LBL_MTS_WH_TLS_KEY_PASSWORD'] = 'Key passphrase';
$mod_strings['LBL_MTS_WH_PAYLOAD_IN'] = 'Send payload in';
$mod_strings['LBL_MTS_WH_PAYLOAD_IN_HELP'] = 'Query string: the same data URL-encoded into the URL (useful for GET and HEAD; a HEAD request never carries a body). Keep payloads small, URLs have length limits.';
