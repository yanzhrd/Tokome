<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    out(405, ['error' => 'Metode tidak diizinkan.']);
}

if (account_current_session() !== null && !account_check_csrf(true)) {
    out(403, ['error' => 'Permintaan ditolak. Muat ulang halaman lalu coba lagi.']);
}

account_destroy_session();
out(200, ['logged_in' => false]);
