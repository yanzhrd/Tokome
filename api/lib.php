<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function out(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function safe_substr(string $str, int $maxLen): string {
    if (function_exists('mb_substr')) {
        return mb_substr($str, 0, $maxLen, 'UTF-8');
    }
    return substr($str, 0, $maxLen);
}

$root = dirname(__DIR__, 2); // satu tingkat di atas public_html
$configFile = $root . '/tokome_config.php';
if (!is_file($configFile)) {
    out(500, ['error' => 'Pembayaran belum dikonfigurasi.']);
}

$cfg = require $configFile;
if (
    !is_array($cfg) ||
    empty($cfg['va']) ||
    !is_string($cfg['va']) ||
    $cfg['va'] === 'ISI_NOMOR_VA_IPAYMU' ||
    empty($cfg['api_key']) ||
    !is_string($cfg['api_key']) ||
    $cfg['api_key'] === 'ISI_API_KEY_IPAYMU' ||
    empty($cfg['site_url']) ||
    !is_string($cfg['site_url'])
) {
    out(500, ['error' => 'Konfigurasi pembayaran tidak valid.']);
}

$dir = $root . '/tokome_orders';
if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
    out(500, ['error' => 'Folder penyimpanan pesanan tidak dapat dibuat.']);
}

function order_path(string $id): string {
    global $dir;
    if (!preg_match('/^TKM-[A-F0-9]{16}$/', $id)) {
        out(404, ['error' => 'Pesanan tidak ditemukan.']);
    }
    return $dir . '/' . $id . '.json';
}

function ipaymu_request_signature(string $method, string $va, string $jsonBody, string $apiKey): string {
    $bodyHash = strtolower(hash('sha256', $jsonBody));
    $stringToSign = strtoupper($method) . ':' . $va . ':' . $bodyHash . ':' . $apiKey;
    return hash_hmac('sha256', $stringToSign, $apiKey);
}

function ipaymu(string $endpointPath, array $body, string $method = 'POST'): array {
    global $cfg;
    if (!function_exists('curl_init')) {
        out(500, ['error' => 'Ekstensi PHP cURL belum aktif di server.']);
    }

    if (!empty($cfg['api_base_url']) && is_string($cfg['api_base_url'])) {
        $baseUrl = rtrim($cfg['api_base_url'], '/');
    } else {
        $host = !empty($cfg['production']) ? 'my.ipaymu.com' : 'sandbox.ipaymu.com';
        $baseUrl = "https://{$host}/api/v2";
    }

    $url = $baseUrl . '/' . ltrim($endpointPath, '/');
    $jsonBody = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonBody === false) {
        out(500, ['error' => 'Gagal menyusun data transaksi.']);
    }

    $va = $cfg['va'];
    $apiKey = $cfg['api_key'];
    $signature = ipaymu_request_signature($method, $va, $jsonBody, $apiKey);
    $timestamp = date('YmdHis');

    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Content-Type: application/json',
            'va: ' . $va,
            'signature: ' . $signature,
            'timestamp: ' . $timestamp,
        ],
    ];

    if (strtoupper($method) === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = $jsonBody;
    }

    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $errNo = curl_errno($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($errNo !== 0 || $raw === false) {
        return ['_http_code' => $httpCode, '_curl_error' => true];
    }

    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        return ['_http_code' => $httpCode];
    }
    $decoded['_http_code'] = $httpCode;
    return $decoded;
}
