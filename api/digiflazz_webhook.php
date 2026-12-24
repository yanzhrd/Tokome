<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/digiflazz.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    out(405, ['error' => 'Metode tidak diizinkan.']);
}

$s = digiflazz_settings();
if ($s['webhook_secret'] === '') {
    // Tanpa secret, webhook tidak dapat diverifikasi, jadi ditolak.
    out(503, ['error' => 'Webhook Digiflazz belum dikonfigurasi.']);
}

$rawBody = (string) file_get_contents('php://input');
$sigHeader = is_string($_SERVER['HTTP_X_HUB_SIGNATURE'] ?? null) ? trim($_SERVER['HTTP_X_HUB_SIGNATURE']) : '';
$expected = 'sha1=' . hash_hmac('sha1', $rawBody, $s['webhook_secret']);
if ($sigHeader === '' || !hash_equals($expected, strtolower($sigHeader))) {
    out(403, ['error' => 'Signature tidak valid.']);
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    out(400, ['error' => 'Payload tidak valid.']);
}

$event = strtolower(is_string($_SERVER['HTTP_X_DIGIFLAZZ_EVENT'] ?? null) ? trim($_SERVER['HTTP_X_DIGIFLAZZ_EVENT']) : '');
if ($event === 'ping' || isset($payload['hook_id']) || isset($payload['sed'])) {
    out(200, ['ok' => true, 'ping' => true]);
}

$data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : null;
if ($data === null) {
    out(400, ['error' => 'Data transaksi tidak ditemukan.']);
}

$refId = is_string($data['ref_id'] ?? null) ? trim($data['ref_id']) : '';
$file = digiflazz_order_file($refId);
if ($file === null || !is_file($file)) {
    // Bukan pesanan website ini (misalnya transaksi dari aplikasi lain). Balas 200 agar tidak dikirim ulang.
    out(200, ['ok' => true, 'ignored' => true]);
}

$result = digiflazz_with_order($file, function (array &$order) use ($data): string {
    if (($order['status'] ?? '') !== 'paid') {
        return 'not_paid';
    }
    $f = (string) ($order['fulfillment'] ?? '');
    if ($f === '' || $f === 'manual') {
        // Website tidak pernah mengirim pesanan ini ke Digiflazz.
        return 'not_sent';
    }

    $sentSku = (string) ($order['digiflazz']['buyer_sku_code'] ?? '');
    $hookSku = is_string($data['buyer_sku_code'] ?? null) ? $data['buyer_sku_code'] : '';
    if ($sentSku !== '' && $hookSku !== '' && $sentSku !== $hookSku) {
        return 'sku_mismatch';
    }

    digiflazz_apply_result($order, $data, 'webhook');
    return 'updated';
});

if ($result !== 'updated') {
    digiflazz_log($refId . ' webhook diabaikan: ' . (string) $result);
}

require_once __DIR__ . '/wallet.php';
try {
    wallet_sync_order_refund($refId);
} catch (\Throwable $e) {
    wallet_log($refId . ' kesalahan saat memeriksa refund.');
}

out(200, ['ok' => true]);
