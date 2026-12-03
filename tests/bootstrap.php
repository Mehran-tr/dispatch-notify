<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG'] ?? false) {
    umask(0o000);
}

// FCM tests need a service account key. Generate a throw-away one instead of committing a
// private key (which would also trip GitHub secret scanning). It only ever talks to FakeGoogleApis.
$fcmKeyFile = dirname(__DIR__).'/var/test/fcm-service-account.json';
if (!is_file($fcmKeyFile)) {
    @mkdir(dirname($fcmKeyFile), 0o777, true);
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
    if (false === $key || !openssl_pkey_export($key, $pem)) {
        throw new RuntimeException('Could not generate the test FCM key (is ext-openssl enabled?).');
    }
    file_put_contents($fcmKeyFile, json_encode([
        'type' => 'service_account',
        'project_id' => 'dispatch-notify-test',
        'client_email' => 'tests@dispatch-notify-test.iam.gserviceaccount.com',
        'private_key' => $pem,
        'token_uri' => 'https://oauth2.googleapis.com/token',
    ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES));
}
