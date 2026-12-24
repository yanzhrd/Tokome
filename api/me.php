<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    out(405, ['error' => 'Metode tidak diizinkan.']);
}

$clientId = account_google_client_id();
$enabled = account_google_enabled();
$resp = [
    'google_enabled'   => $enabled,
    'google_client_id' => $enabled ? $clientId : null,
    'logged_in'        => false,
    'csrf'             => null,
    'user'             => null,
];

$s = account_current_session();
if ($s !== null) {
    require_once __DIR__ . '/wallet.php';
    $u = account_read_user((string) $s['user_id']);
    if ($u !== null) {
        $resp['logged_in'] = true;
        $resp['csrf'] = (string) $s['csrf'];
        $resp['user'] = account_public_user($u);
    }
}

out(200, $resp);
