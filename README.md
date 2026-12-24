# TOKOME v12 - Pembayaran iPaymu (API v2)

## Langkah Pengaturan iPaymu
1. **Daftar akun Sandbox & Production iPaymu**:
   - Untuk uji coba (tanpa verifikasi akun & tanpa daftar IP/domain), daftar di `https://sandbox.ipaymu.com/`.
   - Untuk transaksi asli, daftar akun di `https://my.ipaymu.com/`.
2. **Ambil Nomor VA dan API Key**:
   - Masuk ke dashboard iPaymu -> menu **Integrasi** (atau **Pengaturan -> API Key**).
   - Salin **Nomor VA** dan **API Key** sesuai mode yang dipakai (kredensial Sandbox dan Production berbeda).
3. **Upload file website**:
   - Upload seluruh isi zip ke `public_html` (butuh PHP 7.4+ atau 8.1+ dengan ekstensi `cURL` dan HTTPS aktif).
4. **Buat file konfigurasi di luar `public_html`**:
   - Salin `api/config.example.php` ke **SATU TINGKAT DI ATAS** `public_html` dengan nama `tokome_config.php`.
   - Isi `va`, `api_key`, dan `site_url` (contoh: `https://domainanda.com`), biarkan `'production' => false` dulu untuk uji Sandbox.
5. **Atur URL Callback di dashboard iPaymu**:
   - Di Pengaturan Integrasi Sandbox (dan nanti di Production), isi **Callback / Notify URL** dengan:
     `https://domainanda.com/api/notification.php`
   - Endpoint mendukung format default iPaymu (`application/x-www-form-urlencoded`) maupun `application/json`, dan memverifikasi header `X-Signature` (HMAC-SHA256 menggunakan Nomor VA sebagai secret key).
6. **Uji di Sandbox lalu pindah ke Production**:
   - Lakukan transaksi uji coba di Sandbox sampai status pesanan berubah menjadi `paid`.
   - **Persyaratan resmi Production iPaymu**: sebelum live, pastikan server hosting memakai **IP Statis** yang didaftarkan di **Manajemen IP** iPaymu, serta daftarkan domain website di `https://my.ipaymu.com/domain` (verifikasi domain maksimal 2 hari kerja).
   - Setelah disetujui, ubah `'production' => true` di `tokome_config.php` dan ganti `va` serta `api_key` ke kredensial Production.

## Catatan Penting
- Pesanan tersimpan di folder `tokome_orders` (satu tingkat di atas `public_html`). Status `paid` berarti pembayaran diterima dan produk siap dikirim.
- Sumber harga utama ada di `api/products.json`. Frontend otomatis menyinkronkan harga dan ketersediaan produk dari `api/products.json` saat halaman dibuka.
- Produk WiFi dan tagihan pascabayar (selain Token PLN) ditandai **Segera Hadir** sampai terhubung dengan API biller untuk cek tagihan otomatis.
- Pengguna dapat mengecek status pesanan kapan saja melalui tombol **Cek Pesanan** di navbar atau otomatis setelah kembali dari iPaymu (`?order_id=TKM-...`).

## Pengiriman Otomatis ke Digiflazz

Setelah iPaymu mengonfirmasi pembayaran lunas, website mengirim top up ke Digiflazz satu kali per pesanan (ref_id = kode pesanan TKM-...). Hasilnya dicatat terpisah dari status pembayaran:

| Status pengiriman (internal) | Arti | Yang dilihat pembeli di Cek Pesanan |
| --- | --- | --- |
| success | Digiflazz melaporkan Sukses | Produk Terkirim |
| pending / sending | Digiflazz masih memproses | Pembayaran Diterima · Sedang Diproses |
| manual | SKU belum dipetakan, format ID tidak cocok, atau Digiflazz belum dikonfigurasi | Pembayaran Diterima · Perlu Bantuan |
| failed | Digiflazz gagal (mis. saldo tidak cukup rc 44, SKU tidak ditemukan rc 43) | Pembayaran Diterima · Perlu Bantuan |
| unknown | Tidak ada respons pasti dari Digiflazz | Pembayaran Diterima · Perlu Bantuan |

Pembayaran tetap tercatat `paid` pada semua kasus di atas. Status pengiriman internal dan alasannya tersimpan di file pesanan pada folder `tokome_orders`, dan kejadian penting dicatat di `tokome_orders/digiflazz.log` (keduanya di luar `public_html`).

### Langkah Pengaturan Digiflazz
1. **Ambil kredensial**: di dashboard Digiflazz buka **Atur Koneksi > API**. Salin **Username**, **API Key Development** (untuk uji) dan **API Key Production** (untuk transaksi asli).
2. **Whitelist IP**: di halaman yang sama, tambahkan **IP server hosting** Anda pada whitelist IP Development dan Production. Jika IP tidak terdaftar, Digiflazz menolak dengan rc 45.
3. **Isi konfigurasi**: di `tokome_config.php` (satu tingkat di atas `public_html`), isi `digiflazz_username`, `digiflazz_api_key`, biarkan `digiflazz_testing => true` selama uji coba, dan isi `digiflazz_webhook_secret` dengan kata rahasia buatan Anda. Contoh ada di `api/config.example.php`.
4. **Isi pemetaan SKU**: salin `api/digiflazz_sku.example.php` menjadi `tokome_digiflazz_sku.php` di folder yang sama dengan `tokome_config.php`. Isi `'sku'` setiap nominal dengan **buyer_sku_code** dari daftar harga Buyer Digiflazz Anda. Nominal yang dibiarkan kosong akan diproses manual.
5. **Cek format customer_no**: kolom `'customer_no'` mengatur cara ID pembeli dikirim (`as_is`, `digits`, `id_zone_concat`, `id_zone_paren`, `id_only`). Format Mobile Legends dan game lain berbeda per produk/seller, jadi cocokkan dengan keterangan produk di Digiflazz.
6. **Webhook (opsional, disarankan)**: di **Atur Koneksi > API > Webhook**, isi URL `https://domainanda.com/api/digiflazz_webhook.php` dan isi **Secret** dengan nilai yang sama seperti `digiflazz_webhook_secret`. Webhook memperbarui pesanan yang masih Pending menjadi Sukses/Gagal. Tanpa secret, webhook ditolak. Digiflazz mengirim webhook dari IP 52.74.250.133.
7. **Uji coba**: dengan `digiflazz_testing => true`, Digiflazz hanya menerima SKU dan nomor uji dari halaman Test Case Digiflazz (misalnya buyer_sku_code `xld10`). Untuk menguji alur, isi sementara satu nominal dengan SKU uji tersebut. Setelah berhasil, kembalikan SKU asli, ganti API Key ke Production, lalu ubah `digiflazz_testing => false`.

## Login dengan Google, Profil, dan Dompet DOMPETME

Pengunjung tetap bisa membeli tanpa login (checkout tamu tidak berubah). Pengguna yang login dengan Google mendapatkan:

- **Profil Saya** (tombol nama akun di navbar): nama, email, foto profil Google, saldo DOMPETME, **Riwayat Pembelian** (kode pesanan, produk, nominal, tujuan, total, status pembayaran, status pengiriman, status refund), **Riwayat Refund**, dan **Mutasi DOMPETME**.
- **DOMPETME**: dompet internal. Jika pesanan milik pengguna login sudah dibayar tetapi produk **dipastikan gagal dikirim** oleh Digiflazz (status pengiriman `failed`), total pesanan dikembalikan ke saldo DOMPETME, satu kali per pesanan. Saldo bisa dipakai untuk membayar pesanan berikutnya bila saldo mencukupi seluruh harga.

Aturan refund DOMPETME:

| Kejadian | Hasil |
| --- | --- |
| Pesanan pengguna login, dibayar, Digiflazz melaporkan Gagal | Total pesanan masuk ke DOMPETME (sekali) |
| Status pengiriman manual, unknown, pending, atau sending | Tidak ada refund otomatis (produk mungkin masih terkirim); ditangani seperti sebelumnya |
| iPaymu melaporkan pembayaran di-refund | Dicatat di riwayat refund sebagai "Dikembalikan oleh iPaymu"; tidak ditambah ke DOMPETME karena dana kembali lewat iPaymu |
| Pesanan yang sudah direfund ke DOMPETME lalu dilaporkan Sukses oleh Digiflazz | Refund ditarik kembali bila saldo masih cukup; bila tidak, dicatat di `tokome_orders/dompetme.log` untuk diperiksa admin |
| Pesanan tamu (tanpa login) | Tidak masuk dompet mana pun; tetap ditandai Perlu Bantuan seperti sebelumnya |

Pembayaran dengan DOMPETME hanya bisa untuk seluruh harga. Jika saldo kurang, website memberi tahu dan pembeli tetap bisa membayar lewat iPaymu (tidak ada pembayaran campuran). Jika pesanan yang dibayar dengan DOMPETME gagal dikirim, saldonya dikembalikan ke DOMPETME satu kali.

Data pengguna, sesi, dan saldo disimpan di folder `tokome_users/` dan `tokome_sessions/` satu tingkat di atas `public_html`, di samping `tokome_config.php`. Jangan unggah folder ini ke `public_html`. Kejadian dompet dicatat di `tokome_orders/dompetme.log`.

### Langkah Pengaturan Login Google
1. Buka `https://console.cloud.google.com/` dan buat atau pilih sebuah project.
2. Buka **Google Auth Platform** (sebelumnya "OAuth consent screen"). Isi nama aplikasi (misalnya TOKOME), email dukungan, dan email kontak. Jika diminta memilih audience, pilih **External**, lalu publikasikan aplikasi agar semua akun Google bisa masuk.
3. Buka **Clients** (Kredensial > Buat Kredensial > ID klien OAuth), pilih jenis aplikasi **Web application**.
4. Pada **Authorized JavaScript origins**, tambahkan alamat website tanpa garis miring di akhir, misalnya `https://domainanda.com` (dan `https://www.domainanda.com` bila website juga dibuka dengan www). Tidak perlu mengisi Authorized redirect URIs untuk tombol login ini.
5. Salin **Client ID** (bentuknya seperti `...apps.googleusercontent.com`). Client ID bukan rahasia. Jangan taruh Client secret di website ini; fitur ini tidak memakainya.
6. Di `tokome_config.php` (satu tingkat di atas `public_html`), isi `'google_client_id'` dengan Client ID tersebut. Contoh ada di `api/config.example.php`.
7. Login Google membutuhkan HTTPS dan server harus bisa mengakses `https://www.googleapis.com/oauth2/v3/certs` untuk memeriksa token.

Jika `google_client_id` belum diisi, tombol Masuk menampilkan "Login Google belum diatur" dan seluruh fitur lain tetap berjalan.

Catatan: DOMPETME hanya menerima saldo dari refund. Tidak ada fitur isi ulang saldo.
