<?php
// NOTE: No sugarEntry guard — Module Loader reads this before sugarEntry is defined.
// This is the BASE manifest. Run build.php to generate manifest.php.

$manifest = [
    'acceptable_sugar_versions' => [''],
    'acceptable_sugar_flavors'  => ['CE'],
    'readme'          => '',
    'key'             => 'MTS',
    'author'          => 'MTS',
    'description'     => 'Call Webhook workflow action for SuiteCRM: send record data, related records and signed payloads to any HTTP endpoint - n8n, Zapier, Make or your own API - with Basic, Digest, NTLM, Bearer/JWT, API key, OAuth 2.0 and mTLS authentication. Credentials are stored encrypted.',
    'icon'            => '',
    'is_uninstallable'=> true,
    'name'            => 'MTS Webhook',
    'published_date'  => '2026-12-02',
    'type'            => 'module',
    'version'         => '1.1.0',
];

$installdefs = [
    'id' => 'MTS_Webhook',

    // Copy rules (custom/ + extensions/) are auto-populated by build.php.
    'post_uninstall' => [
        0 => '<basepath>/scripts/post_uninstall.php',
    ],
];
