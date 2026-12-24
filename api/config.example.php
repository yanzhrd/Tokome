<?php
// Salin file ini menjadi tokome_config.php di folder SATU TINGKAT DI ATAS public_html,
// lalu isi Nomor VA dan API Key dari dashboard iPaymu (mulai dari mode Sandbox).
return [
    'production' => false, // Ubah ke true setelah lolos uji Sandbox dan IP/domain terdaftar
    'va'         => 'ISI_NOMOR_VA_IPAYMU',
    'api_key'    => 'ISI_API_KEY_IPAYMU',
    'site_url'   => 'https://domainanda.com',

    // ------------------------------------------------------------------
    // Digiflazz (pengiriman produk otomatis setelah pembayaran iPaymu lunas)
    // Username & API Key: dashboard Digiflazz > Atur Koneksi > API.
    // API Key Development dan Production berbeda.
    // ------------------------------------------------------------------
    'digiflazz_enabled'        => true,
    'digiflazz_username'       => 'ISI_USERNAME_DIGIFLAZZ',
    'digiflazz_api_key'        => 'ISI_API_KEY_DIGIFLAZZ',
    'digiflazz_testing'        => true,  // true = mode testing Digiflazz (tidak memotong saldo). Ubah ke false untuk transaksi asli.
    'digiflazz_webhook_secret' => 'ISI_SECRET_WEBHOOK_DIGIFLAZZ', // Secret yang sama dengan yang diisi di webhook Digiflazz
];
