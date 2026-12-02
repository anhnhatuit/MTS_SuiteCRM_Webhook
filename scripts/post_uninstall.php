<?php
if (!defined('sugarEntry') || !sugarEntry) die('Not A Valid Entry Point');

function post_uninstall()
{
    // The credential encryption key (custom/include/MTS_Webhook/encryption_key.php) is kept on purpose:
    // after a reinstall, the secrets stored in existing workflows can still be decrypted.
    require_once 'modules/Administration/QuickRepairAndRebuild.php';
    $repair = new RepairAndClear();
    $repair->repairAndClearAll(
        ['rebuildExtensions', 'clearTplCache', 'clearLanguageStrings'],
        [translate('LBL_ALL_MODULES')],
        true,
        true
    );
}

post_uninstall(); // REQUIRED — Module Loader calls this file directly
