<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    out(405, ['error' => 'Metode tidak diizinkan.']);
}

$rawBody = (string) file_get_contents('php://input');
$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

$isJson = strpos($contentType, 'application/json') !== false;
$n = null;

if ($isJson) {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $n = $decoded;
    }
} else {
    if (!empty($_POST) && is_array($_POST)) {
        $n = $_POST;
    } else {
        $parsed = [];
        parse_str($rawBody, $parsed);
        if (!empty($parsed)) {
            $n = $parsed;
        } else {
            // Fallback jika header Content-Type tidak diset tetapi body berupa JSON
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $n = $decoded;
                $isJson = true;
            }
        }
    }
}

if (!is_array($n) || empty($n)) {
    out(400, ['error' => 'Payload notifikasi tidak valid.']);
}

$incomingSig = '';
if (!empty($_SERVER['HTTP_X_SIGNATURE']) && is_string($_SERVER['HTTP_X_SIGNATURE'])) {
    $incomingSig = trim($_SERVER['HTTP_X_SIGNATURE']);
} elseif (!empty($n['signature']) && is_string($n['signature'])) {
    $incomingSig = trim($n['signature']);
}

if ($incomingSig === '') {
    out(403, ['error' => 'Signature tidak ditemukan.']);
}

/**
 * Normalisasi tipe data callback sesuai dokumentasi resmi iPaymu (docs.ipaymu.com/id/docs/callback)
 * untuk menghitung HMAC-SHA256 menggunakan Nomor VA sebagai secret key.
 */
function normalize_ipaymu_callback(array $raw, bool $nullStringAsNull = false): array {
    $intFields = ['trx_id', 'status_code', 'transaction_status_code', 'paid_off'];
    $result = [];

    foreach ($raw as $key => $val) {
        if ($key === 'signature') {
            continue;
        }
        if ($key === 'is_escrow') {
            $result[$key] = ($val === true || $val === 1 || $val === '1' || $val === 'true');
        } elseif (in_array($key, $intFields, true) && is_numeric($val)) {
            $result[$key] = (int) $val;
        } elseif ($key === 'additional_info') {
            if (is_array($val)) {
                $result[$key] = $val;
            } elseif ($val === '[]' || $val === '') {
                $result[$key] = [];
            } elseif (is_string($val)) {
                $decodedInfo = json_decode($val, true);
                $result[$key] = is_array($decodedInfo) ? $decodedInfo : $val;
            } else {
                $result[$key] = [];
            }
        } elseif ($nullStringAsNull && $val === 'null') {
            $result[$key] = null;
        } else {
            $result[$key] = is_scalar($val) ? (string) $val : $val;
        }
    }

    if (!array_key_exists('additional_info', $result)) {
        $result['additional_info'] = [];
    }

    return $result;
}

function verify_ipaymu_callback_signature(array $payload, string $incomingSig, string $va, bool $isJson): bool {
    $candidates = [];

    if ($isJson) {
        // Sesuai contoh PHP resmi iPaymu untuk application/json: unset signature, ksort, json_encode
        $rawCopy = $payload;
        unset($rawCopy['signature']);
        $candidates[] = $rawCopy;
    }

    // Sesuai panduan normalisasi resmi iPaymu untuk x-www-form-urlencoded (dan fallback JSON)
    $candidates[] = normalize_ipaymu_callback($payload, false);
    $candidates[] = normalize_ipaymu_callback($payload, true);

    foreach ($candidates as $cand) {
        ksort($cand);
        // json_encode() default meng-escape "/" menjadi "\/" sesuai standar iPaymu
        $jsonBody = json_encode($cand);
        if ($jsonBody === false) {
            continue;
        }
        $expected = hash_hmac('sha256', $jsonBody, $va);
        if (hash_equals($expected, $incomingSig)) {
            return true;
        }
    }

    return false;
}

if (!verify_ipaymu_callback_signature($n, $incomingSig, $cfg['va'], $isJson)) {
    out(403, ['error' => 'Signature tidak valid.']);
}

$orderId = '';
if (is_string($n['reference_id'] ?? null) && $n['reference_id'] !== '') {
    $orderId = trim($n['reference_id']);
} elseif (is_string($n['referenceId'] ?? null) && $n['referenceId'] !== '') {
    $orderId = trim($n['referenceId']);
}

if ($orderId === '') {
    out(400, ['error' => 'Reference ID pesanan tidak ditemukan.']);
}

$file = order_path($orderId);
if (!is_file($file)) {
    out(404, ['error' => 'Pesanan tidak ditemukan.']);
}

$fp = @fopen($file, 'c+');
if ($fp === false) {
    out(500, ['error' => 'Gagal membuka file pesanan.']);
}

if (!flock($fp, LOCK_EX)) {
    fclose($fp);
    out(500, ['error' => 'Gagal mengunci file pesanan.']);
}

$rawOrder = stream_get_contents($fp);
$order = json_decode((string) $rawOrder, true);
if (!is_array($order) || !isset($order['total'])) {
    flock($fp, LOCK_UN);
    fclose($fp);
    out(500, ['error' => 'Data pesanan rusak.']);
}

// Validasi Session ID jika tersedia pada order dan callback
$callbackSid = is_string($n['sid'] ?? null) ? trim($n['sid']) : '';
if (!empty($order['ipaymu_session_id']) && $callbackSid !== '' && !hash_equals((string) $order['ipaymu_session_id'], $callbackSid)) {
    flock($fp, LOCK_UN);
    fclose($fp);
    out(400, ['error' => 'Session ID tidak cocok.']);
}

// Cek nominal: prioritaskan sub_total (nominal produk bersih), fallback ke amount lalu total
$checkAmount = null;
foreach (['sub_total', 'amount', 'total'] as $amtKey) {
    if (isset($n[$amtKey]) && is_numeric($n[$amtKey])) {
        $checkAmount = (float) $n[$amtKey];
        break;
    }
}

if ($checkAmount === null || abs($checkAmount - (float) $order['total']) > 0.01) {
    flock($fp, LOCK_UN);
    fclose($fp);
    out(400, ['error' => 'Nominal tidak cocok.']);
}

$statusText = strtolower(is_string($n['status'] ?? null) ? trim($n['status']) : '');
$statusCode = isset($n['status_code']) && is_numeric($n['status_code']) ? (int) $n['status_code'] : null;
$txStatusCode = isset($n['transaction_status_code']) && is_numeric($n['transaction_status_code'])
    ? (int) $n['transaction_status_code']
    : $statusCode;

$currentStatus = (string) ($order['status'] ?? 'pending');

// Kode status iPaymu: 1 = Berhasil/Settled, 6 = Berhasil/Unsettled, 0 = Pending,
// -2 = Expired, 2 = Cancelled, 3 = Refund, 4 = Error, 5 = Failed
if ($txStatusCode === 1 || $txStatusCode === 6 || $statusCode === 1 || $statusText === 'berhasil') {
    $order['status'] = 'paid';
} elseif ($txStatusCode === 3 || $statusText === 'refund') {
    $order['status'] = 'failed';
    $order['ipaymu_refunded'] = true;
} elseif (
    in_array($txStatusCode, [-2, 2, 4, 5], true) ||
    in_array($statusCode, [-2, 2, 4, 5], true) ||
    in_array($statusText, ['expired', 'gagal', 'failed', 'cancel', 'cancelled'], true)
) {
    if ($currentStatus !== 'paid') {
        $order['status'] = 'failed';
    }
}

if (isset($n['trx_id']) && (is_numeric($n['trx_id']) || is_string($n['trx_id']))) {
    $order['ipaymu_trx_id'] = (string) $n['trx_id'];
}
if ($statusText !== '') {
    $order['ipaymu_status'] = $statusText;
}
if ($txStatusCode !== null) {
    $order['ipaymu_status_code'] = $txStatusCode;
}
if (is_string($n['via'] ?? null) && $n['via'] !== '') {
    $order['payment_method'] = $n['via'];
}
if (is_string($n['channel'] ?? null) && $n['channel'] !== '') {
    $order['payment_channel'] = $n['channel'];
}
$order['updated'] = date('c');

ftruncate($fp, 0);
rewind($fp);
fwrite($fp, json_encode($order, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
fflush($fp);
flock($fp, LOCK_UN);
fclose($fp);

// Pembayaran lunas: kirim produk ke Digiflazz tepat satu kali.
// Fungsi ini tidak pernah mengubah status pembayaran dan aman dipanggil berulang.
if (($order['status'] ?? '') === 'paid') {
    require_once __DIR__ . '/digiflazz.php';
    try {
        digiflazz_fulfill_paid_order($orderId);
    } catch (\Throwable $e) {
        digiflazz_log($orderId . ' kesalahan saat pengiriman otomatis.');
    }
}

// Periksa refund DOMPETME (hanya pesanan pengguna login yang gagal dikirim / di-refund iPaymu).
if (!empty($order['user_id'])) {
    require_once __DIR__ . '/wallet.php';
    try {
        wallet_sync_order_refund($orderId);
    } catch (\Throwable $e) {
        wallet_log($orderId . ' kesalahan saat memeriksa refund.');
    }
}

out(200, ['ok' => true, 'status' => $order['status']]);
