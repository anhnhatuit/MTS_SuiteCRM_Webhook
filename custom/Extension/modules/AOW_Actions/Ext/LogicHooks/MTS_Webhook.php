<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

// Encrypt the credentials of "Call Webhook" workflow actions before they are stored.
$hook_array['before_save'][] = array(
    100,
    'MTS_Webhook encrypt credentials',
    'custom/modules/AOW_Actions/actions/MTS_WebhookSecrets.php',
    'MTS_WebhookSecrets',
    'beforeSave',
);
