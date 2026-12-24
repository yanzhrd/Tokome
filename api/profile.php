<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/wallet.php';
require __DIR__ . '/digiflazz.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    out(405, ['error' => 'Metode tidak diizinkan.']);
}

$s = account_current_session();
if ($s === null) {
    out(401, ['error' => 'Silakan login terlebih dahulu.']);
}
$userId = (string) $s['user_id'];

// Kumpulkan pesanan milik pengguna ini saja.
$mine = [];
foreach (glob($dir . '/TKM-*.json') ?: [] as $f) {
    $o = json_decode((string) @file_get_contents($f), true);
    if (!is_array($o) || !is_string($o['user_id'] ?? null) || !hash_equals($userId, $o['user_id'])) {
        continue;
    }
    $id = (string) ($o['id'] ?? basename($f, '.json'));
    if (!preg_match('/^TKM-[A-F0-9]{16}$/', $id)) {
        continue;
    }
    // Pastikan refund yang tertunda (misalnya hasil webhook) ikut diproses.
    wallet_sync_order_refund($id);
    $o = json_decode((string) @file_get_contents($f), true);
    if (is_array($o)) {
        $mine[] = $o;
    }
}

usort($mine, static function (array $a, array $b): int {
    return strcmp((string) ($b['created'] ?? ''), (string) ($a['created'] ?? ''));
});

function profile_payment_label(array $o): array {
    $st = (string) ($o['status'] ?? 'pending');
    if (!empty($o['ipaymu_refunded'])) {
        return ['refunded', 'Dana dikembalikan iPaymu'];
    }
    if ($st === 'paid') {
        return ['paid', ($o['paid_with'] ?? '') === 'dompetme' ? 'Lunas (DOMPETME)' : 'Lunas'];
    }
    if ($st === 'failed') {
        return ['failed', 'Gagal / Kedaluwarsa'];
    }
    return ['pending', 'Menunggu Pembayaran'];
}

function profile_fulfillment_label(array $o): array {
    if (($o['status'] ?? '') !== 'paid' && empty($o['ipaymu_refunded'])) {
        return ['none', '-'];
    }
    $p = digiflazz_public_fulfillment(array_merge($o, ['status' => 'paid']));
    if ($p === 'sent') {
        return ['sent', 'Produk Terkirim'];
    }
    if ($p === 'processing') {
        return ['processing', 'Sedang Diproses'];
    }
    if ($p === 'manual') {
        return ['manual', 'Perlu Bantuan'];
    }
    return ['none', '-'];
}

$orders = [];
$refunds = [];
foreach ($mine as $o) {
    [$ps, $pl] = profile_payment_label($o);
    [$fs, $fl] = profile_fulfillment_label($o);
    $rf = wallet_refund_public($o);
    $row = [
        'id'                 => (string) ($o['id'] ?? ''),
        'product'            => (string) ($o['product'] ?? ''),
        'product_name'       => (string) ($o['product_name'] ?? $o['product'] ?? ''),
        'item'               => (string) ($o['item'] ?? ''),
        'target'             => (string) ($o['target'] ?? ''),
        'total'              => (int) ($o['total'] ?? 0),
        'payment_method'     => ($o['paid_with'] ?? '') === 'dompetme' ? 'dompetme' : 'ipaymu',
        'payment_status'     => $ps,
        'payment_label'      => $pl,
        'fulfillment_status' => $fs,
        'fulfillment_label'  => $fl,
        'refund_status'      => $rf['status'],
        'refund_label'       => $rf['label'],
        'created'            => (string) ($o['created'] ?? ''),
    ];
    $orders[] = $row;
    if ($rf['status'] !== 'none') {
        $refunds[] = [
            'order_id'     => $row['id'],
            'product_name' => $row['product_name'],
            'item'         => $row['item'],
            'amount'       => (int) ($o['refund']['amount'] ?? $row['total']),
            'status'       => $rf['status'],
            'label'        => $rf['label'],
            'credited'     => $rf['status'] === 'credited',
            'at'           => (string) ($o['refund']['at'] ?? $o['updated'] ?? ''),
        ];
    }
}

$u = account_read_user($userId);
if ($u === null) {
    out(401, ['error' => 'Silakan login terlebih dahulu.']);
}

$ledger = [];
foreach (array_reverse(is_array($u['ledger'] ?? null) ? $u['ledger'] : []) as $e) {
    if (!is_array($e)) {
        continue;
    }
    $ledger[] = [
        'type'          => (string) ($e['type'] ?? ''),
        'order_id'      => (string) ($e['order_id'] ?? ''),
        'amount'        => (int) ($e['amount'] ?? 0),
        'balance_after' => (int) ($e['balance_after'] ?? 0),
        'note'          => (string) ($e['note'] ?? ''),
        'created'       => (string) ($e['created'] ?? ''),
    ];
}

out(200, [
    'user'    => account_public_user($u),
    'orders'  => $orders,
    'refunds' => $refunds,
    'ledger'  => $ledger,
]);
