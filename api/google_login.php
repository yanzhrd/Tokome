<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    out(405, ['error' => 'Metode tidak diizinkan.']);
}

if (!account_google_enabled()) {
    out(503, ['error' => 'Login Google belum diatur.']);
}

// Permintaan login harus berasal dari website ini.
if (!account_check_csrf(false)) {
    out(403, ['error' => 'Permintaan ditolak. Muat ulang halaman lalu coba lagi.']);
}

$in = json_decode((string) file_get_contents('php://input'), true);
$credential = is_array($in) && is_string($in['credential'] ?? null) ? trim($in['credential']) : '';
if ($credential === '') {
    out(400, ['error' => 'Data login Google tidak ditemukan.']);
}

$v = account_verify_google_id_token($credential);
if (empty($v['ok'])) {
    out(401, ['error' => 'Login Google tidak dapat diverifikasi. Silakan coba lagi.']);
}

$user = account_upsert_google_user($v['claims']);
if ($user === null) {
    out(500, ['error' => 'Data pengguna tidak dapat disimpan.']);
}

// Sesi lama (bila ada) diganti dengan sesi baru.
account_destroy_session();
$session = account_create_session((string) $user['id']);
if ($session === null) {
    out(500, ['error' => 'Sesi login tidak dapat dibuat.']);
}

out(200, [
    'logged_in' => true,
    'csrf'      => $session['csrf'],
    'user'      => account_public_user($user),
]);
