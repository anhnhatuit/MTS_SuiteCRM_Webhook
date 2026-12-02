<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

// Register the "Call Webhook" workflow action type.
$aow_actions_list[] = 'MTS_Webhook';
