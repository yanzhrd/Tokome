<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    out(405, ['error' => 'Metode tidak diizinkan.']);
}

$orderId = is_string($_GET['order_id'] ?? null) ? trim($_GET['order_id']) : '';
$file = order_path($orderId);
if (!is_file($file)) {
    out(404, ['error' => 'Pesanan tidak ditemukan.']);
}

$order = json_decode((string) @file_get_contents($file), true);
if (!is_array($order) || empty($order['status'])) {
    out(500, ['error' => 'Data pesanan tidak valid.']);
}

require_once __DIR__ . '/digiflazz.php';

// Jangan kembalikan field 'target' (nomor HP / ID) ke publik tanpa autentikasi.
// 'fulfillment' hanya berisi: sent | processing | manual | none.
out(200, [
    'id'           => $order['id'] ?? $orderId,
    'status'       => $order['status'],
    'product'      => $order['product'] ?? null,
    'product_name' => $order['product_name'] ?? null,
    'item'         => $order['item'] ?? null,
    'total'        => $order['total'] ?? null,
    'created'      => $order['created'] ?? null,
    'updated'      => $order['updated'] ?? null,
    'fulfillment'  => digiflazz_public_fulfillment($order),
]);
