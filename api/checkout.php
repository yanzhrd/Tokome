<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    out(405, ['error' => 'Metode tidak diizinkan.']);
}

$rawInput = file_get_contents('php://input');
$in = json_decode((string) $rawInput, true);
if (!is_array($in)) {
    out(400, ['error' => 'Format permintaan tidak valid.']);
}

$productsRaw = @file_get_contents(__DIR__ . '/products.json');
$products = json_decode((string) $productsRaw, true);
if (!is_array($products)) {
    out(500, ['error' => 'Katalog produk tidak dapat dimuat.']);
}

$pid = is_string($in['product'] ?? null) ? trim($in['product']) : '';
$item = is_string($in['item'] ?? null) ? trim($in['item']) : '';
$target = is_string($in['target'] ?? null) ? trim($in['target']) : '';

if ($pid === '' || $item === '' || !isset($products[$pid]['items'][$item])) {
    out(400, ['error' => 'Produk atau nominal ini belum tersedia untuk dibeli.']);
}

$rawPrice = $products[$pid]['items'][$item];
if (!is_numeric($rawPrice) || (int) $rawPrice <= 0) {
    out(400, ['error' => 'Harga produk tidak valid.']);
}
$price = (int) $rawPrice;

if (!preg_match('/^[A-Za-z0-9_ @.#()+\-\/,]{3,40}$/', $target)) {
    out(400, ['error' => 'ID / nomor tujuan tidak valid (3–40 karakter).']);
}

$id = 'TKM-' . strtoupper(bin2hex(random_bytes(8)));
$productName = (string) ($products[$pid]['name'] ?? $pid);
$itemName = safe_substr($productName . ' - ' . $item, 50);
$siteUrl = rtrim($cfg['site_url'], '/');
$returnUrl = $siteUrl . '/index.html?order_id=' . rawurlencode($id);
$notifyUrl = $siteUrl . '/api/notification.php';

$res = ipaymu('/payment', [
    'product'     => [$itemName],
    'qty'         => ['1'],
    'price'       => [(string) $price],
    'description' => [$productName . ' - ' . $item],
    'returnUrl'   => $returnUrl,
    'notifyUrl'   => $notifyUrl,
    'cancelUrl'   => $returnUrl,
    'referenceId' => $id,
]);

$status = (int) ($res['Status'] ?? 0);
$redirectUrl = is_string($res['Data']['Url'] ?? null) ? $res['Data']['Url'] : '';
$sessionId = is_string($res['Data']['SessionID'] ?? null) ? $res['Data']['SessionID'] : null;

if ($status !== 200 || $redirectUrl === '') {
    out(502, ['error' => 'iPaymu menolak transaksi. Periksa konfigurasi VA, API Key, dan koneksi server.']);
}

$order = [
    'id'                => $id,
    'product'           => $pid,
    'product_name'      => $productName,
    'item'              => $item,
    'target'            => $target,
    'total'             => $price,
    'status'            => 'pending',
    'ipaymu_session_id' => $sessionId,
    'created'           => date('c'),
    'updated'           => date('c'),
];

$saved = @file_put_contents(
    order_path($id),
    json_encode($order, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    LOCK_EX
);
if ($saved === false) {
    out(500, ['error' => 'Gagal menyimpan data pesanan.']);
}

out(200, [
    'order_id'     => $id,
    'redirect_url' => $redirectUrl,
    'session_id'   => $sessionId,
]);
