<?php
declare(strict_types=1);

/**
 * TOKOME - Login dengan Google, sesi pengguna, dan perlindungan CSRF.
 *
 * - ID token Google (JWT RS256) diverifikasi di server: tanda tangan dengan kunci publik
 *   Google, issuer, audience (= google_client_id), masa berlaku, dan email_verified.
 * - Data pengguna & sesi disimpan di folder tokome_users/ dan tokome_sessions/
 *   (satu tingkat di atas public_html), berupa file JSON dengan kunci file.
 * - Cookie sesi: HttpOnly, SameSite=Lax, Secure bila HTTPS.
 *
 * File ini hanya boleh di-include, tidak dipanggil langsung.
 */

const TOKOME_SESSION_COOKIE = 'tokome_session';
const TOKOME_SESSION_TTL = 2592000; // 30 hari
const TOKOME_CLOCK_SKEW = 300;

function account_root(): string {
    global $root;
    return $root;
}

function account_ensure_dir(string $path): bool {
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
        return false;
    }
    return true;
}

function account_users_dir(): string {
    return account_root() . '/tokome_users';
}

function account_sessions_dir(): string {
    return account_root() . '/tokome_sessions';
}

function account_google_client_id(): string {
    global $cfg;
    $id = isset($cfg['google_client_id']) && is_string($cfg['google_client_id']) ? trim($cfg['google_client_id']) : '';
    if ($id === '' || stripos($id, 'ISI_') === 0 || !preg_match('/^[A-Za-z0-9._-]{10,200}$/', $id)) {
        return '';
    }
    return $id;
}

function account_google_enabled(): bool {
    return account_google_client_id() !== '' && function_exists('openssl_verify');
}

function account_is_https(): bool {
    global $cfg;
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    $xfp = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    if ($xfp === 'https') {
        return true;
    }
    return isset($cfg['site_url']) && is_string($cfg['site_url']) && stripos($cfg['site_url'], 'https://') === 0;
}

function account_set_cookie(string $value, int $expires): void {
    if (headers_sent()) {
        return;
    }
    setcookie(TOKOME_SESSION_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => account_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function account_b64url_decode(string $s) {
    if (!preg_match('/^[A-Za-z0-9_-]*$/', $s)) {
        return false;
    }
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) {
        $s .= str_repeat('=', 4 - $pad);
    }
    return base64_decode($s, true);
}

function account_der_len(int $len): string {
    if ($len < 0x80) {
        return chr($len);
    }
    $bytes = ltrim(pack('N', $len), "\x00");
    return chr(0x80 | strlen($bytes)) . $bytes;
}

function account_der_int(string $bytes): string {
    $bytes = ltrim($bytes, "\x00");
    if ($bytes === '') {
        $bytes = "\x00";
    }
    if (ord($bytes[0]) & 0x80) {
        $bytes = "\x00" . $bytes;
    }
    return "\x02" . account_der_len(strlen($bytes)) . $bytes;
}

/** Ubah JWK RSA (n, e) menjadi kunci publik PEM. */
function account_jwk_to_pem(array $jwk): ?string {
    if (($jwk['kty'] ?? '') !== 'RSA' || !is_string($jwk['n'] ?? null) || !is_string($jwk['e'] ?? null)) {
        return null;
    }
    $n = account_b64url_decode($jwk['n']);
    $e = account_b64url_decode($jwk['e']);
    if ($n === false || $e === false || $n === '' || $e === '') {
        return null;
    }
    $rsaKey = account_der_int($n) . account_der_int($e);
    $rsaKey = "\x30" . account_der_len(strlen($rsaKey)) . $rsaKey;
    $bitString = "\x03" . account_der_len(strlen($rsaKey) + 1) . "\x00" . $rsaKey;
    $algId = hex2bin('300d06092a864886f70d0101010500'); // rsaEncryption, NULL
    $spki = $algId . $bitString;
    $spki = "\x30" . account_der_len(strlen($spki)) . $spki;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Ambil kunci publik Google (JWKS), disimpan sementara di luar public_html. */
function account_google_keys(bool $forceRefresh = false): array {
    global $cfg;
    $dir = account_users_dir();
    if (!account_ensure_dir($dir)) {
        return [];
    }
    $cache = $dir . '/google_certs_cache.json';
    if (!$forceRefresh && is_file($cache)) {
        $c = json_decode((string) @file_get_contents($cache), true);
        if (is_array($c) && isset($c['expires'], $c['keys']) && is_array($c['keys']) && (int) $c['expires'] > time()) {
            return $c['keys'];
        }
    }

    $url = 'https://www.googleapis.com/oauth2/v3/certs';
    if (!empty($cfg['google_certs_url']) && is_string($cfg['google_certs_url'])) {
        $url = $cfg['google_certs_url']; // hanya untuk pengujian lokal
    }

    $body = false;
    $ttl = 3600;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADER         => true,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hlen = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        if (is_string($resp) && $code === 200) {
            $headers = substr($resp, 0, $hlen);
            $body = substr($resp, $hlen);
            if (preg_match('/cache-control:[^\r\n]*max-age=(\d+)/i', $headers, $m)) {
                $ttl = max(300, min(86400, (int) $m[1]));
            }
        }
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 12], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $body = @file_get_contents($url, false, $ctx);
    }

    $data = is_string($body) ? json_decode($body, true) : null;
    if (!is_array($data) || !isset($data['keys']) || !is_array($data['keys'])) {
        // Jika Google tidak bisa dihubungi, pakai cache lama bila ada.
        if (is_file($cache)) {
            $c = json_decode((string) @file_get_contents($cache), true);
            if (is_array($c) && isset($c['keys']) && is_array($c['keys'])) {
                return $c['keys'];
            }
        }
        return [];
    }
    @file_put_contents($cache, json_encode(['expires' => time() + $ttl, 'keys' => $data['keys']]), LOCK_EX);
    @chmod($cache, 0600);
    return $data['keys'];
}

/**
 * Verifikasi ID token Google.
 * Mengembalikan ['ok' => true, 'claims' => [...]] atau ['ok' => false, 'error' => '...'].
 */
function account_verify_google_id_token(string $jwt): array {
    $clientId = account_google_client_id();
    if ($clientId === '') {
        return ['ok' => false, 'error' => 'not_configured'];
    }
    if (strlen($jwt) > 8192) {
        return ['ok' => false, 'error' => 'format'];
    }
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        return ['ok' => false, 'error' => 'format'];
    }
    $hRaw = account_b64url_decode($parts[0]);
    $pRaw = account_b64url_decode($parts[1]);
    $sig  = account_b64url_decode($parts[2]);
    if ($hRaw === false || $pRaw === false || $sig === false || $sig === '') {
        return ['ok' => false, 'error' => 'format'];
    }
    $header = json_decode($hRaw, true);
    $claims = json_decode($pRaw, true);
    if (!is_array($header) || !is_array($claims)) {
        return ['ok' => false, 'error' => 'format'];
    }
    if (($header['alg'] ?? '') !== 'RS256' || !is_string($header['kid'] ?? null) || $header['kid'] === '') {
        return ['ok' => false, 'error' => 'alg'];
    }

    $signed = $parts[0] . '.' . $parts[1];
    $verified = false;
    foreach ([false, true] as $refresh) {
        $keys = account_google_keys($refresh);
        foreach ($keys as $jwk) {
            if (!is_array($jwk) || ($jwk['kid'] ?? null) !== $header['kid']) {
                continue;
            }
            $pem = account_jwk_to_pem($jwk);
            if ($pem === null) {
                continue;
            }
            $key = @openssl_pkey_get_public($pem);
            if ($key === false) {
                continue;
            }
            if (openssl_verify($signed, $sig, $key, OPENSSL_ALGO_SHA256) === 1) {
                $verified = true;
            }
            break;
        }
        if ($verified || $keys === []) {
            break;
        }
    }
    if (!$verified) {
        return ['ok' => false, 'error' => 'signature'];
    }

    $iss = $claims['iss'] ?? '';
    if ($iss !== 'accounts.google.com' && $iss !== 'https://accounts.google.com') {
        return ['ok' => false, 'error' => 'issuer'];
    }
    $aud = $claims['aud'] ?? null;
    if (!is_string($aud) || !hash_equals($clientId, $aud)) {
        return ['ok' => false, 'error' => 'audience'];
    }
    if (isset($claims['azp']) && is_string($claims['azp']) && !hash_equals($clientId, $claims['azp'])) {
        return ['ok' => false, 'error' => 'audience'];
    }
    $now = time();
    if (!isset($claims['exp']) || !is_numeric($claims['exp']) || (int) $claims['exp'] <= $now - TOKOME_CLOCK_SKEW) {
        return ['ok' => false, 'error' => 'expired'];
    }
    if (isset($claims['iat']) && is_numeric($claims['iat']) && (int) $claims['iat'] > $now + TOKOME_CLOCK_SKEW) {
        return ['ok' => false, 'error' => 'issued_in_future'];
    }
    $sub = $claims['sub'] ?? '';
    if (!is_string($sub) || !preg_match('/^[0-9]{1,64}$/', $sub)) {
        return ['ok' => false, 'error' => 'subject'];
    }
    $ev = $claims['email_verified'] ?? false;
    if (!($ev === true || $ev === 'true')) {
        return ['ok' => false, 'error' => 'email_not_verified'];
    }
    if (!is_string($claims['email'] ?? null) || !filter_var($claims['email'], FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'email'];
    }

    return ['ok' => true, 'claims' => $claims];
}

function account_user_id_from_sub(string $sub): string {
    return 'g' . hash('sha256', 'tokome-google:' . $sub);
}

function account_user_file(string $userId): ?string {
    if (!preg_match('/^g[a-f0-9]{64}$/', $userId)) {
        return null;
    }
    return account_users_dir() . '/' . $userId . '.json';
}

/**
 * Kunci file JSON, jalankan $fn(&$data, $exists): mixed, simpan bila berubah.
 * $fn boleh mengembalikan nilai; jika melempar, kunci dilepas.
 */
function account_with_json_file(string $file, callable $fn, bool $createIfMissing = false) {
    $fp = @fopen($file, $createIfMissing ? 'c+' : 'r+');
    if ($fp === false) {
        return [false, null];
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return [false, null];
    }
    $raw = (string) stream_get_contents($fp);
    $exists = trim($raw) !== '';
    $data = $exists ? json_decode($raw, true) : null;
    if ($exists && !is_array($data)) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return [false, null];
    }
    if (!$exists) {
        if (!$createIfMissing) {
            flock($fp, LOCK_UN);
            fclose($fp);
            return [false, null];
        }
        $data = [];
    }
    $before = $data;
    try {
        $result = $fn($data, $exists);
    } catch (\Throwable $e) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return [false, null];
    }
    if ($data !== $before || !$exists) {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $json);
            fflush($fp);
        }
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    @chmod($file, 0600);
    return [true, $result];
}

function account_clean_text($v, int $max): string {
    if (!is_string($v)) {
        return '';
    }
    $v = preg_replace('/[\x00-\x1F\x7F]/u', '', $v) ?? '';
    return safe_substr(trim($v), $max);
}

function account_clean_picture($v): string {
    if (!is_string($v) || strlen($v) > 500) {
        return '';
    }
    $p = parse_url($v);
    if (!is_array($p) || ($p['scheme'] ?? '') !== 'https') {
        return '';
    }
    $host = strtolower((string) ($p['host'] ?? ''));
    if ($host !== 'googleusercontent.com' && substr($host, -strlen('.googleusercontent.com')) !== '.googleusercontent.com') {
        return '';
    }
    return $v;
}

/** Buat atau perbarui pengguna dari klaim token yang SUDAH diverifikasi. */
function account_upsert_google_user(array $claims): ?array {
    if (!account_ensure_dir(account_users_dir())) {
        return null;
    }
    $sub = (string) $claims['sub'];
    $userId = account_user_id_from_sub($sub);
    $file = account_user_file($userId);
    if ($file === null) {
        return null;
    }
    [$ok, $user] = account_with_json_file($file, function (array &$u, bool $exists) use ($claims, $userId, $sub): array {
        if (!$exists) {
            $u = [
                'id'         => $userId,
                'google_sub' => $sub,
                'balance'    => 0,
                'ledger'     => [],
                'created'    => date('c'),
            ];
        }
        $u['email'] = strtolower(account_clean_text($claims['email'] ?? '', 254));
        $name = account_clean_text($claims['name'] ?? '', 100);
        $u['name'] = $name !== '' ? $name : ($u['email'] ?? '');
        $u['picture'] = account_clean_picture($claims['picture'] ?? '');
        if (!isset($u['balance']) || !is_int($u['balance']) || $u['balance'] < 0) {
            $u['balance'] = max(0, (int) ($u['balance'] ?? 0));
        }
        if (!isset($u['ledger']) || !is_array($u['ledger'])) {
            $u['ledger'] = [];
        }
        $u['last_login'] = date('c');
        return $u;
    }, true);
    return $ok && is_array($user) ? $user : null;
}

function account_read_user(string $userId): ?array {
    $file = account_user_file($userId);
    if ($file === null || !is_file($file)) {
        return null;
    }
    $u = json_decode((string) @file_get_contents($file), true);
    return is_array($u) ? $u : null;
}

function account_session_file(string $token): ?string {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return account_sessions_dir() . '/' . hash('sha256', $token) . '.json';
}

function account_gc_sessions(): void {
    $d = account_sessions_dir();
    if (!is_dir($d) || random_int(1, 50) !== 1) {
        return;
    }
    foreach (glob($d . '/*.json') ?: [] as $f) {
        $s = json_decode((string) @file_get_contents($f), true);
        if (!is_array($s) || (int) ($s['expires'] ?? 0) < time()) {
            @unlink($f);
        }
    }
}

function account_create_session(string $userId): ?array {
    if (!account_ensure_dir(account_sessions_dir())) {
        return null;
    }
    account_gc_sessions();
    $token = bin2hex(random_bytes(32));
    $csrf = bin2hex(random_bytes(32));
    $file = account_session_file($token);
    $data = [
        'user_id' => $userId,
        'csrf'    => $csrf,
        'created' => time(),
        'expires' => time() + TOKOME_SESSION_TTL,
    ];
    if (@file_put_contents($file, json_encode($data), LOCK_EX) === false) {
        return null;
    }
    @chmod($file, 0600);
    account_set_cookie($token, time() + TOKOME_SESSION_TTL);
    return ['token' => $token, 'csrf' => $csrf];
}

/** Sesi aktif dari cookie, atau null. */
function account_current_session(): ?array {
    static $cached = false;
    static $value = null;
    if ($cached) {
        return $value;
    }
    $cached = true;
    $token = $_COOKIE[TOKOME_SESSION_COOKIE] ?? null;
    if (!is_string($token)) {
        return null;
    }
    $file = account_session_file($token);
    if ($file === null || !is_file($file)) {
        return null;
    }
    $s = json_decode((string) @file_get_contents($file), true);
    if (!is_array($s) || !is_string($s['user_id'] ?? null) || (int) ($s['expires'] ?? 0) < time()) {
        @unlink($file);
        return null;
    }
    if (account_user_file($s['user_id']) === null) {
        return null;
    }
    $s['file'] = $file;
    $value = $s;
    return $value;
}

function account_current_user_id(): ?string {
    $s = account_current_session();
    return $s === null ? null : (string) $s['user_id'];
}

function account_destroy_session(): void {
    $s = account_current_session();
    if ($s !== null && isset($s['file'])) {
        @unlink($s['file']);
    }
    account_set_cookie('', time() - 3600);
}

function account_origin_of(string $url): string {
    $p = parse_url($url);
    if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
        return '';
    }
    $o = strtolower($p['scheme'] . '://' . $p['host']);
    if (!empty($p['port'])) {
        $o .= ':' . (int) $p['port'];
    }
    return $o;
}

/**
 * Perlindungan CSRF untuk permintaan yang mengubah data:
 * - Header Origin (atau Referer) harus sama dengan origin website ini.
 * - Bila ada sesi login, header X-CSRF-Token harus cocok dengan token sesi.
 */
function account_check_csrf(bool $requireTokenWhenLoggedIn = true): bool {
    global $cfg;
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $self = ($account_https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')) ? 'https://' : 'http://';
    $self .= $host;
    $allowed = [$self];
    if (isset($cfg['site_url']) && is_string($cfg['site_url'])) {
        $o = account_origin_of($cfg['site_url']);
        if ($o !== '') {
            $allowed[] = $o;
        }
    }
    // Normalisasi port default
    $allowed = array_map(static function (string $o): string {
        return preg_replace('/:(80|443)$/', '', rtrim($o, '/')) ?? $o;
    }, $allowed);

    $origin = '';
    if (!empty($_SERVER['HTTP_ORIGIN']) && is_string($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== 'null') {
        $origin = account_origin_of($_SERVER['HTTP_ORIGIN']);
    } elseif (!empty($_SERVER['HTTP_REFERER']) && is_string($_SERVER['HTTP_REFERER'])) {
        $origin = account_origin_of($_SERVER['HTTP_REFERER']);
    }
    if ($origin === '') {
        // Tanpa Origin/Referer: hanya diterima bila tidak ada sesi login (checkout tamu lama).
        if (account_current_session() !== null) {
            return false;
        }
    } else {
        $origin = preg_replace('/:(80|443)$/', '', $origin) ?? $origin;
        if (!in_array($origin, $allowed, true)) {
            return false;
        }
    }

    $s = account_current_session();
    if ($s !== null && $requireTokenWhenLoggedIn) {
        $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($t) || $t === '' || !is_string($s['csrf'] ?? null) || !hash_equals($s['csrf'], $t)) {
            return false;
        }
    }
    return true;
}

function account_public_user(array $u): array {
    return [
        'name'    => (string) ($u['name'] ?? ''),
        'email'   => (string) ($u['email'] ?? ''),
        'picture' => (string) ($u['picture'] ?? ''),
        'balance' => max(0, (int) ($u['balance'] ?? 0)),
    ];
}
