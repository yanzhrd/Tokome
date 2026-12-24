<?php
// Salin file ini menjadi tokome_config.php di folder SATU TINGKAT DI ATAS public_html,
// lalu isi Nomor VA dan API Key dari dashboard iPaymu (mulai dari mode Sandbox).
return [
    'production' => false, // Ubah ke true setelah lolos uji Sandbox dan IP/domain terdaftar
    'va'         => 'ISI_NOMOR_VA_IPAYMU',
    'api_key'    => 'ISI_API_KEY_IPAYMU',
    'site_url'   => 'https://tokome.store',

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

    // ------------------------------------------------------------------
    // Login dengan Google (opsional)
    // Client ID dari Google Cloud Console > Google Auth Platform > Clients
    // (tipe: Web application). Contoh bentuk: 1234567890-abc.apps.googleusercontent.com
    // Biarkan ISI_GOOGLE_CLIENT_ID jika login Google belum dipakai; website tetap berjalan
    // dan tombol login menampilkan "Login Google belum diatur".
    // ------------------------------------------------------------------
    'google_client_id'         => 'https://250240581394-8b0gqlk16n0kuvaqspethmktsko59dp2.apps.googleusercontent.com',
];
