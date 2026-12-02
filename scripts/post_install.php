<?php
if (!defined('sugarEntry') || !sugarEntry) die('Not A Valid Entry Point');

function post_install()
{
    // Registers the "Call Webhook" workflow action, its language strings and the credential
    // encryption hook (Extensions).
    require_once 'modules/Administration/QuickRepairAndRebuild.php';
    $repair = new RepairAndClear();
    $repair->repairAndClearAll(
        ['rebuildExtensions', 'clearTplCache', 'clearLanguageStrings'],
        [translate('LBL_ALL_MODULES')],
        true,
        true
    );
}
