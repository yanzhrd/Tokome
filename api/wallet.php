<?php
declare(strict_types=1);

/**
 * TOKOME - Dompet internal DOMPETME.
 *
 * Aturan refund ke DOMPETME:
 *  - Pesanan milik pengguna login (punya user_id) yang pembayarannya sudah diterima.
 *  - Pengiriman produk harus DIPASTIKAN GAGAL oleh Digiflazz (fulfillment = 'failed'),
 *    atau iPaymu melaporkan pembayaran di-refund.
 *  - Status manual, unknown, pending, sending TIDAK diberi refund otomatis, karena produk
 *    mungkin masih terkirim.
 *  - Setiap pesanan hanya dikreditkan SATU kali (ditandai di file pesanan, di bawah kunci file).
 *  - Pesanan tamu (tanpa user_id) tidak pernah dikreditkan.
 *  - Bila pesanan yang sudah dikembalikan ke DOMPETME kemudian dilaporkan terkirim (Sukses),
 *    kredit ditarik kembali bila saldo masih cukup; bila tidak, ditandai untuk pemeriksaan admin.
 *
 * Semua perubahan saldo dilakukan di dalam kunci file pengguna, sehingga permintaan
 * bersamaan tidak bisa memakai atau mengembalikan saldo dua kali. Saldo tidak pernah negatif.
 */

require_once __DIR__ . '/auth.php';

function wallet_log(string $message): void {
    global $root;
    @file_put_contents($root . '/tokome_orders/dompetme.log', '[' . date('c') . '] ' . $message . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function wallet_balance(string $userId): int {
    $u = account_read_user($userId);
    return $u === null ? 0 : max(0, (int) ($u['balance'] ?? 0));
}

/**
 * Potong saldo untuk membayar pesanan. Atomik: hanya berhasil bila saldo >= jumlah.
 * Mengembalikan: 'ok' | 'insufficient' | 'error'
 */
function wallet_debit_for_order(string $userId, string $orderId, int $amount): string {
    $file = account_user_file($userId);
    if ($file === null || $amount <= 0) {
        return 'error';
    }
    [$ok, $res] = account_with_json_file($file, function (array &$u) use ($orderId, $amount): string {
        foreach (($u['ledger'] ?? []) as $e) {
            if (is_array($e) && ($e['type'] ?? '') === 'payment' && ($e['order_id'] ?? '') === $orderId) {
                return 'error'; // pesanan ini sudah pernah dibayar dari dompet
            }
        }
        $bal = max(0, (int) ($u['balance'] ?? 0));
        if ($bal < $amount) {
            return 'insufficient';
        }
        $u['balance'] = $bal - $amount;
        $u['ledger'][] = [
            'id'       => 'W-' . strtoupper(bin2hex(random_bytes(6))),
            'type'     => 'payment',
            'order_id' => $orderId,
            'amount'   => -$amount,
            'balance_after' => $u['balance'],
            'note'     => 'Pembayaran pesanan dengan saldo DOMPETME',
            'created'  => date('c'),
        ];
        return 'ok';
    });
    return $ok && is_string($res) ? $res : 'error';
}

/** Kembalikan potongan saldo bila pesanan gagal dibuat setelah saldo dipotong. */
function wallet_undo_debit(string $userId, string $orderId, int $amount): void {
    $file = account_user_file($userId);
    if ($file === null) {
        return;
    }
    account_with_json_file($file, function (array &$u) use ($orderId, $amount): bool {
        $found = false;
        foreach (($u['ledger'] ?? []) as $i => $e) {
            if (is_array($e) && ($e['type'] ?? '') === 'payment' && ($e['order_id'] ?? '') === $orderId) {
                $found = true;
                unset($u['ledger'][$i]);
            }
        }
        if ($found) {
            $u['ledger'] = array_values($u['ledger']);
            $u['balance'] = max(0, (int) ($u['balance'] ?? 0)) + $amount;
        }
        return $found;
    });
    wallet_log($orderId . ' potongan saldo dibatalkan karena pesanan gagal disimpan.');
}

/**
 * Periksa satu pesanan dan kreditkan refund DOMPETME bila syarat terpenuhi.
 * Aman dipanggil berulang kali.
 */
function wallet_sync_order_refund(string $orderId): void {
    global $dir;
    if (!preg_match('/^TKM-[A-F0-9]{16}$/', $orderId)) {
        return;
    }
    $file = $dir . '/' . $orderId . '.json';
    if (!is_file($file)) {
        return;
    }
    $snapshot = json_decode((string) @file_get_contents($file), true);
    if (!is_array($snapshot)) {
        return;
    }
    $userId = is_string($snapshot['user_id'] ?? null) ? $snapshot['user_id'] : '';
    $userFile = $userId !== '' ? account_user_file($userId) : null;
    if ($userFile === null || !is_file($userFile)) {
        return; // pesanan tamu atau pengguna tidak dikenal
    }
    $hasRefund = is_array($snapshot['refund'] ?? null);
    $f = (string) ($snapshot['fulfillment'] ?? '');
    $st = (string) ($snapshot['status'] ?? '');
    $ipaymuRefund = !empty($snapshot['ipaymu_refunded']);
    $paidLike = $st === 'paid' || $ipaymuRefund;
    $eligible = $paidLike && ($f === 'failed' || $ipaymuRefund);
    $needsReversal = $hasRefund && !empty($snapshot['refund']['credited']) && $f === 'success';
    if (!$eligible && !$needsReversal ) {
        return;
    }
    if ($hasRefund && !empty($snapshot['refund']['credited']) && !$needsReversal) {
        return;
    }
    if ($hasRefund && !empty($snapshot['refund']['reversed'])) {
        return;
    }

    require_once __DIR__ . '/digiflazz.php';

    // Kunci file pengguna lebih dulu, lalu file pesanan (urutan kunci selalu sama).
    account_with_json_file($userFile, function (array &$u) use ($file, $orderId, $userId): bool {
        digiflazz_with_order($file, function (array &$order) use (&$u, $orderId, $userId): bool {
            if (($order['user_id'] ?? '') !== $userId) {
                return false;
            }
            $amount = (int) ($order['total'] ?? 0);
            if ($amount <= 0) {
                return false;
            }
            $f = (string) ($order['fulfillment'] ?? '');
            $st = (string) ($order['status'] ?? '');
            $ipaymuRefund = !empty($order['ipaymu_refunded']);
            $paidLike = $st === 'paid' || $ipaymuRefund;
            $refund = is_array($order['refund'] ?? null) ? $order['refund'] : null;

            // Sudah pernah dikreditkan: cek apakah produk ternyata terkirim.
            if ($refund !== null && !empty($refund['credited'])) {
                if ($f === 'success' && empty($refund['reversed'])) {
                    $bal = max(0, (int) ($u['balance'] ?? 0));
                    if ($bal >= $amount) {
                        $u['balance'] = $bal - $amount;
                        $u['ledger'][] = [
                            'id'       => 'W-' . strtoupper(bin2hex(random_bytes(6))),
                            'type'     => 'reversal',
                            'order_id' => $orderId,
                            'amount'   => -$amount,
                            'balance_after' => $u['balance'],
                            'note'     => 'Refund DOMPETME ditarik kembali karena produk dilaporkan terkirim',
                            'created'  => date('c'),
                        ];
                        $order['refund']['reversed'] = true;
                        $order['refund']['reversed_at'] = date('c');
                        wallet_log($orderId . ' refund ditarik kembali: produk terkirim.');
                    } else {
                        $order['refund']['review'] = true;
                        wallet_log($orderId . ' PERLU PEMERIKSAAN: produk terkirim setelah refund, saldo tidak cukup untuk menarik refund.');
                    }
                }
                return true;
            }

            if (!$paidLike) {
                return false;
            }
            if ($refund !== null && empty($refund['credited'])) {
                return true; // refund iPaymu sudah dicatat; dana kembali lewat iPaymu, tidak dikreditkan lagi
            }
            if ($ipaymuRefund && $f === 'failed' && ($order['paid_with'] ?? '') !== 'dompetme') {
                $order['refund'] = [
                    'credited' => false,
                    'amount'   => $amount,
                    'reason'   => 'ipaymu_refund',
                    'at'       => date('c'),
                ];
                wallet_log($orderId . ' refund iPaymu dicatat; tidak dikreditkan ke DOMPETME agar tidak dobel.');
                return true;
            }

            $bal = max(0, (int) ($u['balance'] ?? 0));
            if ($f === 'failed') {
                $u['balance'] = $bal + $amount;
                $u['ledger'][] = [
                    'id'       => 'W-' . strtoupper(bin2hex(random_bytes(6))),
                    'type'     => 'refund',
                    'order_id' => $orderId,
                    'amount'   => $amount,
                    'balance_after' => $u['balance'],
                    'note'     => 'Refund karena produk gagal dikirim',
                    'created'  => date('c'),
                ];
                $order['refund'] = [
                    'credited' => true,
                    'amount'   => $amount,
                    'reason'   => $ipaymuRefund ? 'delivery_failed_and_ipaymu_refund' : 'delivery_failed',
                    'at'       => date('c'),
                ];
                wallet_log($orderId . ' refund DOMPETME ' . $amount . ' dikreditkan.');
                return true;
            }

            if ($ipaymuRefund && ($refund === null)) {
                // iPaymu mengembalikan dana ke metode pembayaran asal: dicatat, tidak dikreditkan ke DOMPETME.
                $order['refund'] = [
                    'credited' => false,
                    'amount'   => $amount,
                    'reason'   => 'ipaymu_refund',
                    'at'       => date('c'),
                ];
                wallet_log($orderId . ' refund iPaymu dicatat (tidak dikreditkan ke DOMPETME).');
            }
            return true;
        });
        return true;
    });
}

/** Label refund untuk ditampilkan ke pemilik pesanan. */
function wallet_refund_public(array $order): array {
    $r = is_array($order['refund'] ?? null) ? $order['refund'] : null;
    if ($r === null) {
        if (!empty($order['ipaymu_refunded'])) {
            return ['status' => 'ipaymu_refunded', 'label' => 'Dikembalikan oleh iPaymu'];
        }
        return ['status' => 'none', 'label' => '-'];
    }
    if (!empty($r['reversed'])) {
        return ['status' => 'reversed', 'label' => 'Refund ditarik kembali (produk terkirim)'];
    }
    if (!empty($r['credited'])) {
        return ['status' => 'credited', 'label' => 'Dikembalikan ke DOMPETME'];
    }
    return ['status' => 'ipaymu_refunded', 'label' => 'Dikembalikan oleh iPaymu'];
}
