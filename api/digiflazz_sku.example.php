<?php
// ======================================================================
// TOKOME - Pemetaan SKU Digiflazz
// ======================================================================
// Salin file ini menjadi tokome_digiflazz_sku.php di folder SATU TINGKAT
// DI ATAS public_html (folder yang sama dengan tokome_config.php).
//
// Isi 'sku' dengan buyer_sku_code dari akun Digiflazz Anda
// (menu Produk / Daftar Harga Buyer di Digiflazz). Kode SKU ditentukan
// oleh akun Digiflazz masing-masing, jadi TIDAK ada kode bawaan di sini.
// Biarkan 'sku' kosong ('') jika produk belum dipetakan: pesanan yang
// sudah dibayar untuk produk itu TIDAK dikirim ke Digiflazz dan ditandai
// untuk diproses manual. Pembayaran tetap tercatat lunas.
//
// 'customer_no' menentukan cara mengubah ID/nomor tujuan yang diketik
// pembeli menjadi customer_no untuk Digiflazz:
//   'as_is'          -> dikirim persis seperti yang diketik pembeli
//   'digits'         -> hanya angka; +62 di awal diubah menjadi 0 (0812...)
//   'id_zone_concat' -> "User ID (Zone ID)" digabung tanpa pemisah, mis. 12345678 (1234) -> 123456781234
//   'id_zone_paren'  -> "User ID (Zone ID)" ditulis 12345678(1234)
//   'id_only'        -> hanya User ID, Zone ID dibuang
// Format yang benar berbeda per produk dan per seller Digiflazz.
// Cek deskripsi produk di daftar harga Digiflazz / tanya seller, lalu uji
// dengan mode testing sebelum dipakai untuk transaksi asli.
// Nilai di bawah hanyalah saran awal berdasarkan label input di website.
// ======================================================================

return [
    // PUBG Mobile
    "pubgm" => [
        "30 UC" => ['sku' => '', 'customer_no' => 'as_is'],
        "60 UC" => ['sku' => '', 'customer_no' => 'as_is'],
        "300 + 25 UC" => ['sku' => '', 'customer_no' => 'as_is'],
        "600 + 60 UC" => ['sku' => '', 'customer_no' => 'as_is'],
        "1500 + 300 UC" => ['sku' => '', 'customer_no' => 'as_is'],
        "3000 + 850 UC" => ['sku' => '', 'customer_no' => 'as_is'],
        "6000 + 2100 UC" => ['sku' => '', 'customer_no' => 'as_is'],
        "Royale Pass Pack" => ['sku' => '', 'customer_no' => 'as_is'],
        "Elite Pass Plus" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Mobile Legends
    "mlbb" => [
        "5 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "19 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "44 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "86 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "172 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "257 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "344 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "514 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "706 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "1412 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "2010 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "4830 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "6030 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "10050 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "21330 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "Weekly Diamond Pass" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "Twilight Pass" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
    ],
    // Free Fire
    "ff" => [
        "5 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "12 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "50 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "70 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "140 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "355 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "720 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "1450 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "2180 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "3640 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "7290 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "36500 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "73100 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "Membership Mingguan" => ['sku' => '', 'customer_no' => 'as_is'],
        "Membership Bulanan" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Honor of Kings
    "hok" => [
        "16 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "80 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "240 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "400 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "560 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "830 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "1245 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "2508 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "4180 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "8360 Tokens" => ['sku' => '', 'customer_no' => 'as_is'],
        "Weekly Card" => ['sku' => '', 'customer_no' => 'as_is'],
        "Weekly Card Plus" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Magic Chess: Go Go
    "mcgg" => [
        "5 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "86 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "172 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "257 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "514 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "706 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "1163 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "2010 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "4830 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "6042 Diamonds" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
        "Weekly Card" => ['sku' => '', 'customer_no' => 'id_zone_concat'],
    ],
    // Roblox (Robux)
    "roblox" => [
        "80 Robux" => ['sku' => '', 'customer_no' => 'as_is'],
        "160 Robux" => ['sku' => '', 'customer_no' => 'as_is'],
        "400 Robux" => ['sku' => '', 'customer_no' => 'as_is'],
        "800 Robux" => ['sku' => '', 'customer_no' => 'as_is'],
        "1700 Robux" => ['sku' => '', 'customer_no' => 'as_is'],
        "4500 Robux" => ['sku' => '', 'customer_no' => 'as_is'],
        "10000 Robux" => ['sku' => '', 'customer_no' => 'as_is'],
        "11000 Robux" => ['sku' => '', 'customer_no' => 'as_is'],
        "24000 Robux" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Valorant
    "valorant" => [
        "475 VP" => ['sku' => '', 'customer_no' => 'as_is'],
        "1000 VP" => ['sku' => '', 'customer_no' => 'as_is'],
        "2050 VP" => ['sku' => '', 'customer_no' => 'as_is'],
        "3650 VP" => ['sku' => '', 'customer_no' => 'as_is'],
        "5350 VP" => ['sku' => '', 'customer_no' => 'as_is'],
        "11000 VP" => ['sku' => '', 'customer_no' => 'as_is'],
        "16350 VP" => ['sku' => '', 'customer_no' => 'as_is'],
        "22000 VP" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Honkai: Star Rail
    "hsr" => [
        "60 Oneiric Shard" => ['sku' => '', 'customer_no' => 'as_is'],
        "300+30 Oneiric Shard" => ['sku' => '', 'customer_no' => 'as_is'],
        "980+110 Oneiric Shard" => ['sku' => '', 'customer_no' => 'as_is'],
        "1980+260 Oneiric Shard" => ['sku' => '', 'customer_no' => 'as_is'],
        "3280+600 Oneiric Shard" => ['sku' => '', 'customer_no' => 'as_is'],
        "6480+1600 Oneiric Shard" => ['sku' => '', 'customer_no' => 'as_is'],
        "Express Supply Pass" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Call of Duty: Mobile
    "codm" => [
        "31 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "63 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "128 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "321 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "645 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "1373 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "2060 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "3564 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "7656 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "15312 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "38280 CP" => ['sku' => '', 'customer_no' => 'as_is'],
        "76560 CP" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // EA SPORTS FC Mobile
    "fcmobile" => [
        "40 FC Points" => ['sku' => '', 'customer_no' => 'as_is'],
        "100 FC Points" => ['sku' => '', 'customer_no' => 'as_is'],
        "500 FC Points" => ['sku' => '', 'customer_no' => 'as_is'],
        "1050 FC Points" => ['sku' => '', 'customer_no' => 'as_is'],
        "2200 FC Points" => ['sku' => '', 'customer_no' => 'as_is'],
        "5750 FC Points" => ['sku' => '', 'customer_no' => 'as_is'],
        "12000 FC Points" => ['sku' => '', 'customer_no' => 'as_is'],
        "Star Pass" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Steam Wallet IDR
    "steam" => [
        "Voucher Rp 12.000" => ['sku' => '', 'customer_no' => 'as_is'],
        "Voucher Rp 45.000" => ['sku' => '', 'customer_no' => 'as_is'],
        "Voucher Rp 60.000" => ['sku' => '', 'customer_no' => 'as_is'],
        "Voucher Rp 90.000" => ['sku' => '', 'customer_no' => 'as_is'],
        "Voucher Rp 120.000" => ['sku' => '', 'customer_no' => 'as_is'],
        "Voucher Rp 250.000" => ['sku' => '', 'customer_no' => 'as_is'],
        "Voucher Rp 400.000" => ['sku' => '', 'customer_no' => 'as_is'],
        "Voucher Rp 600.000" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // TikTok Coins
    "tiktok" => [
        "30 Coins" => ['sku' => '', 'customer_no' => 'as_is'],
        "70 Coins" => ['sku' => '', 'customer_no' => 'as_is'],
        "140 Coins" => ['sku' => '', 'customer_no' => 'as_is'],
        "350 Coins" => ['sku' => '', 'customer_no' => 'as_is'],
        "700 Coins" => ['sku' => '', 'customer_no' => 'as_is'],
        "1400 Coins" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Bigo Live
    "bigo" => [
        "21 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "42 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "84 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "210 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
        "600 Diamonds" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Netflix Premium
    "netflix" => [
        "1 Bulan Mobile" => ['sku' => '', 'customer_no' => 'as_is'],
        "1 Bulan Basic" => ['sku' => '', 'customer_no' => 'as_is'],
        "1 Bulan Standard" => ['sku' => '', 'customer_no' => 'as_is'],
        "1 Bulan Premium 4K" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Vidio Premier
    "vidio" => [
        "Platinum 7 Hari" => ['sku' => '', 'customer_no' => 'as_is'],
        "Platinum 30 Hari" => ['sku' => '', 'customer_no' => 'as_is'],
        "Diamond Mobile 30 Hari" => ['sku' => '', 'customer_no' => 'as_is'],
        "Diamond All Device 30 Hari" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Spotify Premium
    "spotify" => [
        "Mini 7 Hari" => ['sku' => '', 'customer_no' => 'as_is'],
        "Individual 1 Bulan" => ['sku' => '', 'customer_no' => 'as_is'],
        "Individual 3 Bulan" => ['sku' => '', 'customer_no' => 'as_is'],
        "Duo 1 Bulan" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // WeTV VIP
    "wetv" => [
        "VIP 1 Bulan" => ['sku' => '', 'customer_no' => 'as_is'],
        "VIP 3 Bulan" => ['sku' => '', 'customer_no' => 'as_is'],
        "VIP 6 Bulan" => ['sku' => '', 'customer_no' => 'as_is'],
        "VIP 12 Bulan" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Discord Nitro
    "discord" => [
        "Nitro Basic 1 Bulan" => ['sku' => '', 'customer_no' => 'as_is'],
        "Nitro Basic 1 Tahun" => ['sku' => '', 'customer_no' => 'as_is'],
        "Nitro Full 1 Bulan" => ['sku' => '', 'customer_no' => 'as_is'],
    ],
    // Telkomsel
    "telkomsel" => [
        "Pulsa 5.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 10.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 25.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 100.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Data 12 GB / 30 Hari" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // by.U
    "byu" => [
        "Pulsa 10.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 25.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Kuota 10 GB / 30 Hari" => ['sku' => '', 'customer_no' => 'digits'],
        "Kuota 20 GB / 30 Hari" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // Indosat Ooredoo (IM3)
    "indosat" => [
        "Pulsa 5.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 10.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 25.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Freedom Internet 15 GB" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // Tri (3) Indonesia
    "tri" => [
        "Pulsa 5.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 10.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 25.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Happy 18 GB / 30 Hari" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // XL Axiata
    "xl" => [
        "Pulsa 5.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 10.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 25.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Xtra Combo Flex M (20 GB)" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // AXIS
    "axis" => [
        "Pulsa 5.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 10.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 25.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Bronet 24 Jam 12 GB" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // Smartfren
    "smartfren" => [
        "Pulsa 5.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 10.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Pulsa 25.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Kuota Nonstop 12 GB" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // PLN Listrik
    "pln" => [
        "Token Rp 20.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Token Rp 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Token Rp 100.000" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // DANA
    "dana" => [
        "Saldo Rp 20.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 100.000" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // GoPay
    "gopay" => [
        "Saldo Rp 20.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 100.000" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // OVO
    "ovo" => [
        "Saldo Rp 20.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 100.000" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // ShopeePay
    "shopeepay" => [
        "Saldo Rp 20.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 100.000" => ['sku' => '', 'customer_no' => 'digits'],
    ],
    // LinkAja
    "linkaja" => [
        "Saldo Rp 20.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 50.000" => ['sku' => '', 'customer_no' => 'digits'],
        "Saldo Rp 100.000" => ['sku' => '', 'customer_no' => 'digits'],
    ],
];
