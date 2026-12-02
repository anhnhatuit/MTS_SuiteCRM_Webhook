<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

// Action-type label (convention: LBL_ + strtoupper(action name)).
$mod_strings['LBL_MTS_WEBHOOK'] = 'Webhook aufrufen';
$mod_strings['LBL_MTS_WH_SECTION_REQUEST'] = 'Anfrage';
$mod_strings['LBL_MTS_WH_SECTION_PAYLOAD'] = 'Payload';
$mod_strings['LBL_MTS_WH_URL'] = 'Endpunkt-URL';
$mod_strings['LBL_MTS_WH_METHOD'] = 'HTTP-Methode';
$mod_strings['LBL_MTS_WH_CONTENT_TYPE'] = 'Content-Type';
$mod_strings['LBL_MTS_WH_EVENT_TYPE'] = 'Ereignistyp';
$mod_strings['LBL_MTS_WH_EVENT_TYPE_HELP'] = 'Wird als "type" im Body und im Header X-Webhook-Event gesendet. Leer lassen für modul.created / modul.updated.';
$mod_strings['LBL_MTS_WH_SEND_ALL_FIELDS'] = 'Alle Felder senden';
$mod_strings['LBL_MTS_WH_SEND_ALL_FIELDS_HELP'] = 'Sendet alle Felder des Datensatzes. Nur für vertrauenswürdige Endpunkte aktivieren.';
$mod_strings['LBL_MTS_WH_FIELDS'] = 'Felder';
$mod_strings['LBL_MTS_WH_FIELD'] = 'Feld';
$mod_strings['LBL_MTS_WH_JSON_KEY'] = 'JSON-Schlüssel';
$mod_strings['LBL_MTS_WH_ADD_FIELD'] = 'Feld hinzufügen';
$mod_strings['LBL_MTS_WH_FIELDS_HELP'] = 'Nur die hier aufgeführten Felder werden gesendet.';
$mod_strings['LBL_MTS_WH_HEADERS'] = 'Header';
$mod_strings['LBL_MTS_WH_HEADER_NAME'] = 'Name';
$mod_strings['LBL_MTS_WH_HEADER_VALUE'] = 'Wert';
$mod_strings['LBL_MTS_WH_ADD_HEADER'] = 'Header hinzufügen';
$mod_strings['LBL_MTS_WH_HEADERS_HELP'] = 'Z. B. Authorization: Bearer TOKEN, X-API-Key: KEY.';
$mod_strings['LBL_MTS_WH_SIGNATURE'] = 'Signatur';
$mod_strings['LBL_MTS_WH_SIGNATURE_TYPE'] = 'Typ';
$mod_strings['LBL_MTS_WH_SECRET'] = 'Signaturschlüssel';
$mod_strings['LBL_MTS_WH_SIGNATURE_HEADER'] = 'Signatur-Header';
$mod_strings['LBL_MTS_WH_SECTION_RELATED'] = 'Verknüpfte Datensätze';
$mod_strings['LBL_MTS_WH_ADD_RELATIONSHIP'] = 'Beziehung hinzufügen';
$mod_strings['LBL_MTS_WH_RELATED_HELP'] = 'Wird unter "relationships" mit Beziehungsname, Modul und Typ (one / many) gesendet. Jeder verknüpfte Datensatz enthält seine ID und die aufgeführten Felder. Höchstens 100 Datensätze pro Beziehung.';
$mod_strings['LBL_MTS_WH_SECTION_AUTH'] = 'Authentifizierung';
$mod_strings['LBL_MTS_WH_AUTH_TYPE'] = 'Typ';
$mod_strings['LBL_MTS_WH_AUTH_USERNAME'] = 'Benutzername';
$mod_strings['LBL_MTS_WH_AUTH_PASSWORD'] = 'Passwort';
$mod_strings['LBL_MTS_WH_AUTH_TOKEN'] = 'Token';
$mod_strings['LBL_MTS_WH_AUTH_TOKEN_HELP'] = 'Wird als "Authorization: Bearer ..." gesendet (statisches Token oder JWT).';
$mod_strings['LBL_MTS_WH_API_KEY_IN'] = 'Senden in';
$mod_strings['LBL_MTS_WH_API_KEY_NAME'] = 'Schlüsselname';
$mod_strings['LBL_MTS_WH_API_KEY_VALUE'] = 'Schlüsselwert';
$mod_strings['LBL_MTS_WH_OAUTH_TOKEN_URL'] = 'Token-URL';
$mod_strings['LBL_MTS_WH_OAUTH_HELP'] = 'Das Access Token wird mit grant_type=client_credentials angefordert, bis zum Ablauf zwischengespeichert und als Bearer-Token gesendet.';
$mod_strings['LBL_MTS_WH_OAUTH_CLIENT_ID'] = 'Client-ID';
$mod_strings['LBL_MTS_WH_OAUTH_CLIENT_SECRET'] = 'Client-Secret';
$mod_strings['LBL_MTS_WH_OAUTH_SCOPE'] = 'Scope';
$mod_strings['LBL_MTS_WH_OAUTH_AUDIENCE'] = 'Audience';
$mod_strings['LBL_MTS_WH_OAUTH_AUDIENCE_HELP'] = 'Optional, von manchen Anbietern benötigt (z. B. Auth0).';
$mod_strings['LBL_MTS_WH_OAUTH_CLIENT_AUTH'] = 'Client-Authentifizierung';
$mod_strings['LBL_MTS_WH_TLS_CERT'] = 'Client-Zertifikat';
$mod_strings['LBL_MTS_WH_TLS_HELP'] = 'Optionales mTLS: Pfad der PEM-Zertifikatsdatei auf dem CRM-Server. Mit jedem Typ oben kombinierbar.';
$mod_strings['LBL_MTS_WH_TLS_KEY'] = 'Privater Schlüssel';
$mod_strings['LBL_MTS_WH_TLS_KEY_PASSWORD'] = 'Schlüssel-Passphrase';
$mod_strings['LBL_MTS_WH_PAYLOAD_IN'] = 'Payload senden in';
$mod_strings['LBL_MTS_WH_PAYLOAD_IN_HELP'] = 'Query-String: dieselben Daten URL-kodiert in der URL (nützlich für GET und HEAD; eine HEAD-Anfrage hat nie einen Body). Payload klein halten, URLs haben Längenbegrenzungen.';
