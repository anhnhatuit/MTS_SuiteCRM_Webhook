<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Encryption at rest for the credentials of the "Call Webhook" workflow action.
 *
 * - AES-256-GCM, stored as "mtsenc:v1:" . base64(iv . tag . ciphertext).
 * - The 32-byte key lives in a file (KEY_FILE), not in the database, like SuiteCRM's custom/blowfish keys:
 *   a database dump alone does not reveal the secrets. Keep the key file in backups; without it the
 *   secrets must be entered again.
 * - before_save hook on AOW_Actions encrypts SECRET_FIELDS and custom header values; run_action decrypts.
 *   Values that are not encrypted (saved before this existed) are used as they are.
 * - The edit form never outputs a saved secret: it shows MASK, and posting MASK back keeps the stored value.
 */
class MTS_WebhookSecrets
{
    public const PREFIX = 'mtsenc:v1:';
    public const MASK = '__mts_secret_unchanged__';
    public const SECRET_FIELDS = array(
        'auth_password', 'auth_token', 'api_key_value', 'oauth_client_secret', 'tls_key_password', 'signing_secret',
    );
    private const KEY_FILE = 'custom/include/MTS_Webhook/encryption_key.php';

    private static $key;

    /**
     * Logic hook: AOW_Actions before_save.
     */
    public function beforeSave($bean, $event, $arguments)
    {
        if ($bean->action !== 'MTS_Webhook' || empty($bean->parameters)) {
            return;
        }
        $params = unserialize(base64_decode($bean->parameters), array('allowed_classes' => false));
        if (!is_array($params)) {
            return;
        }
        $bean->parameters = base64_encode(serialize(self::encryptParams($params, self::storedParams($bean->id))));
    }

    /**
     * Encrypt the secret values of posted params; MASK keeps the previously stored (encrypted) value.
     */
    public static function encryptParams(array $params, array $stored)
    {
        foreach (self::SECRET_FIELDS as $field) {
            if (!isset($params[$field])) {
                continue;
            }
            $value = self::plain($params[$field]);
            if ($value === self::MASK) {
                $params[$field] = self::encrypt(self::plain($stored[$field] ?? ''));
            } else {
                $params[$field] = self::encrypt($value);
            }
        }
        if (isset($params['header_value']) && is_array($params['header_value'])) {
            foreach ($params['header_value'] as $i => $value) {
                $params['header_value'][$i] = self::encrypt(self::plain($value));
            }
        }
        return $params;
    }

    /**
     * Decrypt the secret values (used by run_action and the edit form).
     */
    public static function decryptParams(array $params)
    {
        foreach (self::SECRET_FIELDS as $field) {
            if (isset($params[$field]) && is_string($params[$field])) {
                $params[$field] = self::decrypt($params[$field]);
            }
        }
        if (isset($params['header_value']) && is_array($params['header_value'])) {
            foreach ($params['header_value'] as $i => $value) {
                $params['header_value'][$i] = self::decrypt((string)$value);
            }
        }
        return $params;
    }

    public static function isEncrypted($value)
    {
        return is_string($value) && strpos($value, self::PREFIX) === 0;
    }

    public static function encrypt($plain)
    {
        $plain = (string)$plain;
        if ($plain === '' || self::isEncrypted($plain)) {
            return $plain;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt($value)
    {
        $value = (string)$value;
        if (!self::isEncrypted($value)) {
            return $value;
        }
        $raw = base64_decode(substr($value, strlen(self::PREFIX)), true);
        $plain = ($raw !== false && strlen($raw) > 28)
            ? openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16))
            : false;
        if ($plain === false) {
            $GLOBALS['log']->error('MTS_Webhook: cannot decrypt a stored secret (encryption key changed or missing?)');
            return '';
        }
        return $plain;
    }

    /** Stored (still encrypted) params of an existing action, to keep masked secrets. */
    private static function storedParams($id)
    {
        if (empty($id)) {
            return array();
        }
        $db = DBManagerFactory::getInstance();
        $raw = $db->getOne('SELECT parameters FROM aow_actions WHERE id = ' . $db->quoted($id));
        $params = $raw ? unserialize(base64_decode($raw), array('allowed_classes' => false)) : false;
        return is_array($params) ? $params : array();
    }

    /** Posted values arrive HTML-entity encoded (securexss). */
    private static function plain($value)
    {
        return html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function key()
    {
        if (self::$key !== null) {
            return self::$key;
        }
        if (!is_file(self::KEY_FILE)) {
            if (!is_dir(dirname(self::KEY_FILE))) {
                mkdir(dirname(self::KEY_FILE), 0750, true);
            }
            $content = "<?php\nif (!defined('sugarEntry') || !sugarEntry) {\n    die('Not A Valid Entry Point');\n}\n\n"
                . "// MTS Webhook: key for the encrypted workflow credentials. Keep it in backups; do not share.\n"
                . "return '" . base64_encode(random_bytes(32)) . "';\n";
            file_put_contents(self::KEY_FILE, $content, LOCK_EX);
            chmod(self::KEY_FILE, 0640);
        }
        self::$key = base64_decode((string)include self::KEY_FILE);
        return self::$key;
    }
}
