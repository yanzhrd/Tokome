<?php
declare(strict_types=1);

/**
 * TOKOME - Pengiriman otomatis ke supplier Digiflazz (Buyer API, prabayar).
 *
 * Referensi resmi:
 *  - Topup:    POST https://api.digiflazz.com/v1/transaction
 *              body: username, buyer_sku_code, customer_no, ref_id,
 *                    sign = md5(username + apiKey + ref_id), testing (opsional)
 *  - Webhook:  header X-Hub-Signature = "sha1=" + hmac_sha1(raw body, secret)
 *              header X-Digiflazz-Event = create | update | ping
 *
 * Aturan utama:
 *  - Hanya pesanan berstatus 'paid' (dikonfirmasi iPaymu) yang dikirim.
 *  - Satu pesanan hanya dikirim SATU kali (klaim atomik + ref_id = ID pesanan).
 *  - Tidak pernah mengubah status pembayaran.
 */

const DIGIFLAZZ_STALE_SENDING_SECONDS = 180;

function digiflazz_settings(): array {
    global $cfg, $root;
    $c = is_array($cfg) ? $cfg : [];

    $username = isset($c['digiflazz_username']) && is_string($c['digiflazz_username']) ? trim($c['digiflazz_username']) : '';
    $apiKey   = isset($c['digiflazz_api_key']) && is_string($c['digiflazz_api_key']) ? trim($c['digiflazz_api_key']) : '';
    $secret   = isset($c['digiflazz_webhook_secret']) && is_string($c['digiflazz_webhook_secret']) ? trim($c['digiflazz_webhook_secret']) : '';

    $configured = $username !== '' && $apiKey !== ''
        && $username !== 'ISI_USERNAME_DIGIFLAZZ'
        && $apiKey !== 'ISI_API_KEY_DIGIFLAZZ';

    $base = 'https://api.digiflazz.com/v1';
    if (!empty($c['digiflazz_api_base_url']) && is_string($c['digiflazz_api_base_url'])) {
        $base = rtrim($c['digiflazz_api_base_url'], '/');
    }

    $skuFile = $root . '/tokome_digiflazz_sku.php';
    if (!empty($c['digiflazz_sku_file']) && is_string($c['digiflazz_sku_file'])) {
        $skuFile = $c['digiflazz_sku_file'];
    }

    return [
        'enabled'        => array_key_exists('digiflazz_enabled', $c) ? (bool) $c['digiflazz_enabled'] : true,
        'configured'     => $configured,
        'username'       => $username,
        'api_key'        => $apiKey,
        'testing'        => !empty($c['digiflazz_testing']),
        'webhook_secret' => ($secret !== '' && $secret !== 'ISI_SECRET_WEBHOOK_DIGIFLAZZ') ? $secret : '',
        'base_url'       => $base,
        'sku_file'       => $skuFile,
    ];
}

function digiflazz_log(string $message): void {
    global $root;
    $line = '[' . date('c') . '] ' . $message . PHP_EOL;
    @file_put_contents($root . '/tokome_orders/digiflazz.log', $line, FILE_APPEND | LOCK_EX);
}

function digiflazz_load_sku_map(string $file): ?array {
    if (!is_file($file)) {
        return null;
    }
    try {
        $map = require $file;
    } catch (\Throwable $e) {
        digiflazz_log('File pemetaan SKU tidak dapat dibaca: ' . basename($file));
        return null;
    }
    return is_array($map) ? $map : null;
}

/**
 * Cari entri pemetaan untuk produk + nominal.
 * Menerima bentuk ['sku' => '...', 'customer_no' => '...'] atau string SKU langsung.
 */
function digiflazz_find_mapping(array $map, string $product, string $item): ?array {
    if (!isset($map[$product]) || !is_array($map[$product])) {
        return null;
    }
    $entry = $map[$product][$item] ?? null;
    if ($entry === null) {
        // Cocokkan tanpa memperhatikan besar/kecil huruf dan spasi berlebih
        $norm = static fn(string $s): string => strtolower(preg_replace('/\s+/', ' ', trim($s)) ?? '');
        foreach ($map[$product] as $key => $val) {
            if (is_string($key) && $norm($key) === $norm($item)) {
                $entry = $val;
                break;
            }
        }
    }
    if (is_string($entry)) {
        $entry = ['sku' => $entry];
    }
    if (!is_array($entry)) {
        return null;
    }
    $sku = isset($entry['sku']) && is_scalar($entry['sku']) ? trim((string) $entry['sku']) : '';
    if ($sku === '' || stripos($sku, 'ISI_') === 0) {
        return null;
    }
    $format = isset($entry['customer_no']) && is_string($entry['customer_no']) ? trim($entry['customer_no']) : 'as_is';
    return ['sku' => $sku, 'customer_no' => $format];
}

/**
 * Ubah ID/nomor tujuan dari pembeli menjadi customer_no sesuai format yang dipilih.
 * Mengembalikan null jika format tidak cocok (pesanan lalu diproses manual).
 */
function digiflazz_format_customer_no(string $target, string $format): ?string {
    $t = trim($target);
    if ($t === '') {
        return null;
    }

    switch ($format) {
        case 'as_is':
            return $t;

        case 'digits':
            $d = preg_replace('/[^0-9+]/', '', $t) ?? '';
            if (strpos($d, '+62') === 0) {
                $d = '0' . substr($d, 3);
            } elseif (strpos($d, '628') === 0 && strlen($d) >= 10) {
                $d = '0' . substr($d, 2);
            }
            $d = preg_replace('/\D/', '', $d) ?? '';
            return $d !== '' ? $d : null;

        case 'id_zone_concat':
        case 'id_zone_paren':
        case 'id_only':
            if (preg_match('/^(\d{3,15})\s*[\(\[]\s*(\d{1,6})\s*[\)\]]\s*$/', $t, $m)) {
                $id = $m[1];
                $zone = $m[2];
            } elseif (preg_match('/^(\d{3,15})\s*[\s\/,\-|]\s*(\d{1,6})$/', $t, $m)) {
                $id = $m[1];
                $zone = $m[2];
            } else {
                return null; // Zone ID tidak ditemukan
            }
            if ($format === 'id_zone_concat') {
                return $id . $zone;
            }
            if ($format === 'id_zone_paren') {
                return $id . '(' . $zone . ')';
            }
            return $id;

        default:
            return null;
    }
}

function digiflazz_post_transaction(array $s, string $sku, string $customerNo, string $refId): array {
    if (!function_exists('curl_init')) {
        return ['_error' => 'curl_missing'];
    }
    $body = [
        'username'       => $s['username'],
        'buyer_sku_code' => $sku,
        'customer_no'    => $customerNo,
        'ref_id'         => $refId,
        'sign'           => md5($s['username'] . $s['api_key'] . $refId),
    ];
    if (!empty($s['testing'])) {
        $body['testing'] = true;
    }
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ch = curl_init($s['base_url'] . '/transaction');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $json,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Content-Type: application/json'],
    ]);
    $raw = curl_exec($ch);
    $errNo = curl_errno($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errNo !== 0 || $raw === false) {
        return ['_error' => 'network', '_http_code' => $http];
    }
    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded) || !isset($decoded['data']) || !is_array($decoded['data'])) {
        return ['_error' => 'bad_response', '_http_code' => $http];
    }
    $data = $decoded['data'];
    $data['_http_code'] = $http;
    return $data;
}

/**
 * Terjemahkan respons/webhook Digiflazz menjadi status pengiriman internal.
 * Status Digiflazz: Sukses | Pending | Gagal. RC 03 = Pending, 99 = Pending (router).
 */
function digiflazz_interpret(array $data): string {
    $status = strtolower(trim(is_string($data['status'] ?? null) ? $data['status'] : ''));
    $rc = isset($data['rc']) && is_scalar($data['rc']) ? trim((string) $data['rc']) : '';

    if ($status === 'sukses' || ($status === '' && $rc === '00')) {
        return 'success';
    }
    if ($status === 'pending' || $rc === '03' || $rc === '99') {
        return 'pending';
    }
    if ($status === 'gagal') {
        return 'failed';
    }
    return 'unknown';
}

function digiflazz_order_file(string $orderId): ?string {
    global $dir;
    if (!preg_match('/^TKM-[A-F0-9]{16}$/', $orderId)) {
        return null;
    }
    return $dir . '/' . $orderId . '.json';
}

/**
 * Kunci file pesanan, jalankan $mutator(array &$order): mixed, simpan jika berubah.
 */
function digiflazz_with_order(string $file, callable $mutator) {
    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return null;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return null;
    }
    $order = json_decode((string) stream_get_contents($fp), true);
    if (!is_array($order)) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return null;
    }
    $before = $order;
    $result = $mutator($order);
    if ($order !== $before) {
        $order['updated'] = date('c');
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($order, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fp);
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    return $result;
}

function digiflazz_set_fulfillment(array &$order, string $status, string $note = ''): void {
    $order['fulfillment'] = $status;
    if ($note !== '') {
        $order['fulfillment_note'] = $note;
    }
    $order['fulfillment_updated'] = date('c');
}

/**
 * Simpan hasil dari Digiflazz (respons langsung atau webhook) ke pesanan.
 * Status akhir 'success' tidak pernah diturunkan kembali.
 */
function digiflazz_apply_result(array &$order, array $data, string $source): void {
    $result = digiflazz_interpret($data);
    $current = (string) ($order['fulfillment'] ?? '');

    $order['digiflazz'] = array_merge(is_array($order['digiflazz'] ?? null) ? $order['digiflazz'] : [], [
        'last_source'  => $source,
        'status'       => is_string($data['status'] ?? null) ? $data['status'] : null,
        'rc'           => isset($data['rc']) && is_scalar($data['rc']) ? (string) $data['rc'] : null,
        'message'      => is_string($data['message'] ?? null) ? safe_substr($data['message'], 200) : null,
        'updated'      => date('c'),
    ]);
    if (isset($data['sn']) && is_scalar($data['sn']) && (string) $data['sn'] !== '') {
        $order['digiflazz']['sn'] = safe_substr((string) $data['sn'], 200);
    }
    if (isset($data['price']) && is_numeric($data['price'])) {
        $order['digiflazz']['price'] = (int) $data['price'];
    }

    if ($current === 'success' && $result !== 'success') {
        return; // jangan turunkan status yang sudah sukses
    }

    if ($result === 'success') {
        digiflazz_set_fulfillment($order, 'success', 'Produk terkirim oleh Digiflazz.');
    } elseif ($result === 'pending') {
        digiflazz_set_fulfillment($order, 'pending', 'Digiflazz masih memproses.');
    } elseif ($result === 'failed') {
        digiflazz_set_fulfillment($order, 'failed', 'Digiflazz menolak/menggagalkan transaksi. Perlu ditangani manual.');
    } else {
        digiflazz_set_fulfillment($order, 'unknown', 'Respons Digiflazz tidak dikenali. Periksa dashboard Digiflazz.');
    }
}

/**
 * Kirim pesanan yang sudah dibayar ke Digiflazz, tepat satu kali.
 * Aman dipanggil berulang (callback iPaymu ganda tidak membuat pesanan supplier ganda).
 */
function digiflazz_fulfill_paid_order(string $orderId): void {
    $file = digiflazz_order_file($orderId);
    if ($file === null || !is_file($file)) {
        return;
    }
    $s = digiflazz_settings();

    // 1) Klaim atomik: hanya satu proses yang boleh mengirim.
    $claim = digiflazz_with_order($file, function (array &$order) use ($s): ?array {
        if (($order['status'] ?? '') !== 'paid') {
            return null;
        }
        $f = (string) ($order['fulfillment'] ?? '');
        if ($f !== '' && $f !== 'sending_stale_retry') {
            return null; // sudah pernah diklaim/diproses
        }

        if (!$s['enabled'] || !$s['configured']) {
            digiflazz_set_fulfillment($order, 'manual', 'Digiflazz belum dikonfigurasi/diaktifkan.');
            return null;
        }

        $map = digiflazz_load_sku_map($s['sku_file']);
        $mapping = $map === null ? null : digiflazz_find_mapping($map, (string) ($order['product'] ?? ''), (string) ($order['item'] ?? ''));
        if ($mapping === null) {
            digiflazz_set_fulfillment($order, 'manual', $map === null
                ? 'File pemetaan SKU Digiflazz tidak ditemukan.'
                : 'SKU Digiflazz belum dipetakan untuk produk/nominal ini.');
            return null;
        }

        $customerNo = digiflazz_format_customer_no((string) ($order['target'] ?? ''), $mapping['customer_no']);
        if ($customerNo === null) {
            digiflazz_set_fulfillment($order, 'manual', 'Format ID/nomor tujuan tidak cocok dengan format customer_no yang dipilih.');
            return null;
        }

        $order['fulfillment_attempts'] = (int) ($order['fulfillment_attempts'] ?? 0) + 1;
        $order['digiflazz'] = [
            'ref_id'         => (string) $order['id'],
            'buyer_sku_code' => $mapping['sku'],
            'customer_no'    => $customerNo,
            'testing'        => (bool) $s['testing'],
            'sent_at'        => date('c'),
        ];
        digiflazz_set_fulfillment($order, 'sending', 'Mengirim ke Digiflazz.');

        return ['sku' => $mapping['sku'], 'customer_no' => $customerNo, 'ref_id' => (string) $order['id']];
    });

    if (!is_array($claim)) {
        return;
    }

    // 2) Panggil Digiflazz di luar kunci file.
    $data = digiflazz_post_transaction($s, $claim['sku'], $claim['customer_no'], $claim['ref_id']);

    // 3) Simpan hasil.
    digiflazz_with_order($file, function (array &$order) use ($data, $claim): bool {
        if (isset($data['_error'])) {
            // Tidak diketahui apakah Digiflazz menerima permintaan. Jangan kirim ulang otomatis.
            $order['digiflazz'] = array_merge(is_array($order['digiflazz'] ?? null) ? $order['digiflazz'] : [], [
                'last_source' => 'response',
                'error'       => (string) $data['_error'],
                'updated'     => date('c'),
            ]);
            if (($order['fulfillment'] ?? '') === 'sending') {
                digiflazz_set_fulfillment($order, 'unknown', 'Tidak ada respons pasti dari Digiflazz. Periksa dashboard Digiflazz sebelum mengirim manual.');
            }
            digiflazz_log($claim['ref_id'] . ' tanpa respons pasti: ' . $data['_error']);
            return true;
        }

        // Jika webhook sudah lebih dulu memperbarui status, jangan timpa sukses dengan pending.
        $respRef = is_string($data['ref_id'] ?? null) ? $data['ref_id'] : $claim['ref_id'];
        if ($respRef !== $claim['ref_id']) {
            digiflazz_log($claim['ref_id'] . ' respons dengan ref_id berbeda diabaikan.');
            return true;
        }
        if (($order['fulfillment'] ?? '') === 'success') {
            return true;
        }
        digiflazz_apply_result($order, $data, 'response');
        return true;
    });
}

/**
 * Status pengiriman untuk ditampilkan ke pembeli (tanpa data internal).
 * Nilai: sent | processing | manual | none
 */
function digiflazz_public_fulfillment(array $order): string {
    if (($order['status'] ?? '') !== 'paid') {
        return 'none';
    }
    $f = (string) ($order['fulfillment'] ?? '');
    if ($f === 'success') {
        return 'sent';
    }
    if ($f === 'pending' || $f === 'sending') {
        if ($f === 'sending') {
            $t = strtotime((string) ($order['fulfillment_updated'] ?? '')) ?: 0;
            if ($t > 0 && time() - $t > DIGIFLAZZ_STALE_SENDING_SECONDS) {
                return 'manual';
            }
        }
        return 'processing';
    }
    // manual, failed, unknown, atau pesanan lama sebelum integrasi
    return 'manual';
}
