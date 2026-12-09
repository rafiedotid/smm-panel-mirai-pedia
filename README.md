# Source Code SMM Panel PHP Gratis — Mirai Pedia (Native PHP + PWA)

**Download gratis:** [v1.0.0](https://github.com/rafiedotid/source-code-smm-panel-php-gratis/releases/tag/v1.0.0) — `smm-panel-mirai-pedia-v1.0.0.zip`

Panel SMM (Social Media Marketing) lengkap berbasis **PHP native** untuk menjual layanan social media — seperti followers, likes, views, dan subscribers — dengan provider default **Mirai Pedia**.

User bisa daftar, isi saldo (deposit), lalu order layanan secara manual dari panel atau otomatis lewat API. Semua order diteruskan ke provider, dan statusnya disinkronkan kembali secara berkala lewat cron.

Tidak memakai Laravel, React, Node.js, atau build step apa pun. Upload file ke hosting, import database, isi konfigurasi, panel langsung jalan — dan bisa di-install di HP sebagai aplikasi berkat dukungan **PWA**.

---

## Fitur Utama

### Halaman Publik
- Landing page dengan statistik layanan dan layanan unggulan
- Katalog layanan (`services.php`) per kategori
- Blog / artikel (`blog.php`) dan halaman dinamis (`page.php`)
- SEO: meta dinamis, `sitemap.php`, dan `robots.txt`

### Panel User (`user/`)
- Dashboard dan ringkasan saldo
- Order layanan satuan (`order.php`) dan **mass order** (`mass-order.php`)
- Riwayat order, refill, dan laporan (`reports.php`)
- Deposit saldo (`deposit.php`) + riwayat deposit dan **mutasi saldo**
- Program **affiliate**: link referral, komisi, dan penarikan
- **API Keys** pribadi + halaman dokumentasi API (`api-docs.php`)
- Tiket bantuan, leaderboard, profil, dan *service insight*

### Panel Admin (`admin/`)
- Dashboard statistik dan grafik
- Kelola user, grup user (diskon & komisi affiliate per grup), dan harga khusus (`custom-prices.php`)
- Kelola order, refill, kategori, dan layanan
- Kelola **provider** dan sinkronisasi layanan dari provider
- Kelola deposit, metode pembayaran, dan payment gateway
- Akuntansi: ledger dan mutasi saldo
- Kelola tiket, artikel (`posts.php`), halaman (`pages.php`), dan blok konten
- Kelola API keys, leaderboard, log aktivitas, sitemap, cron, dan pengaturan situs

### Provider
- Provider default: **Mirai Pedia** (`includes/MiraiPediaProvider.php`)
- Arsitektur adapter lewat `ProviderClient` dan `ProviderService`, sehingga provider SMM lain bisa ditambahkan mengikuti pola yang sama
- Sinkronisasi otomatis: daftar layanan, profil/saldo provider, status order, dan status refill

### Pembayaran
- **Duitku** — callback di `callbacks/duitku.php`
- **PayDisini** — callback di `callbacks/paydisini.php`
- Metode pembayaran manual juga didukung dan dikelola dari panel admin
- Deposit yang melewati batas waktu otomatis dibatalkan oleh cron

### PWA (Progressive Web App)
- Manifest dinamis (`manifest.php`) — nama, warna tema, dan ikon mengikuti pengaturan situs
- Service worker (`sw.js`) dan halaman offline (`offline.html`)
- Ikon lengkap: 192px, 512px, dan maskable — panel bisa di-*install* di HP seperti aplikasi native

---

## API

Panel ini menyediakan **dua API**:

### 1. REST API — `api/`
Untuk user/mitra yang order dari aplikasinya sendiri.

- **Auth:** `Authorization: Bearer <API_KEY>`, header `X-Api-Key`, atau parameter POST `api_key`
- **Format respons:** JSON (`status: true/false`)

| Method | Path | Keterangan |
|---|---|---|
| GET | `/api/services` | Daftar layanan aktif (`?category_id=`, `?type=`) |
| GET | `/api/profile` | Info akun + saldo |
| GET | `/api/balance` | Alias dari profile |
| POST | `/api/order` | Buat order: `service_id`, `target`, `quantity` |
| POST | `/api/status` | Status order: `order_id` (pisahkan koma), `live` |
| POST | `/api/refill` | Refill order: `order_id` |

Contoh order:

```bash
curl -X POST https://domain.com/api/order \
  -H "Authorization: Bearer API_KEY_ANDA" \
  -d "service_id=1&target=username&quantity=100"
```

API key dibuat dari panel user (**API Keys**), dari panel admin, atau manual lewat database:

```sql
INSERT INTO api_keys (user_id, name, api_key, status)
VALUES (1, 'Website', SHA2(UUID(), 256), 'active');
```

### 2. API v2 (standar panel SMM) — `api/v2.php`
Kompatibel dengan format API panel SMM pada umumnya, memakai parameter `key` dan `action`:

| `action` | Keterangan |
|---|---|
| `services` | Daftar semua layanan |
| `add` | Buat order baru |
| `status` | Cek status order |
| `balance` | Cek saldo akun |
| `refill` | Minta refill |
| `refill_status` | Cek status refill |
| `cancel` | Batalkan order |

---

## Teknologi

- **PHP native 8.2+** (bundle ini disiapkan untuk PHP 8.4)
- **MySQL 8+** dengan PDO
- cURL untuk komunikasi ke API provider & payment gateway
- HTML/CSS/Vanilla JavaScript + **Tailwind CSS** (file lokal di `assets/vendor/`)
- Tanpa framework, tanpa Composer, tanpa npm

---

## Struktur Folder

```
├── admin/        Panel admin
├── user/         Panel user/member
├── auth/         Login, register, lupa & reset password
├── api/          REST API + API v2 + file schema SQL tambahan
├── callbacks/    Callback payment gateway & auth
├── config/       Konfigurasi utama (config.php)
├── cron/         Cron job sinkronisasi
├── includes/     Service & logika inti (Order, Deposit, Accounting,
│                 Provider, Payment Gateway, Auth, Mail, SEO, dll.)
├── migrations/   Migrasi database tambahan
├── assets/       Ikon PWA, gambar, dan vendor JS
├── storage/      Cache panel
├── index.php     Landing page
├── services.php  Katalog layanan publik
├── manifest.php  Manifest PWA (dinamis)
├── sw.js         Service worker PWA
└── ntfvrwfb_smmai.sql  Dump database utama (struktur + data awal)
```

---

## Instalasi

1. **Upload** semua file ke hosting / server (PHP 8.2+, MySQL 8+, ekstensi `pdo_mysql` dan `curl` aktif).
2. **Buat database** MySQL baru, lalu import:
   - Dump utama: `ntfvrwfb_smmai.sql`
   - Bila diperlukan, jalankan juga schema tambahan di folder `api/` (`api/schema.sql` untuk tabel `api_keys` & `api_requests`) dan `migrations/`.
3. **Konfigurasi** lewat environment variable (disarankan) atau `config/config.php`:
   - `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `APP_KEY` — kunci enkripsi aplikasi, **ganti dari nilai default**
   - `MIRAI_API_KEY` & `MIRAI_SECRET_KEY` — kredensial provider Mirai Pedia
   - `DUITKU_API_KEY` / `PAYDISINI_API_KEY` — bila gateway pembayaran dipakai
4. Pastikan folder `storage/` dan `assets/uploads/` bisa ditulis web server.
5. Atur **cron job** (lihat bagian Cron).
6. Login sebagai admin dan lengkapi pengaturan situs, metode pembayaran, dan provider dari panel admin.

> ⚠️ **Penting:** dump database dan `config.php` bawaan berisi data contoh (termasuk akun admin contoh dan nilai default database). Segera ganti password admin dan semua kredensial default sebelum panel dipakai produksi. Repo ini **publik**, jadi jangan pernah memakai kredensial contoh ini di server produksi.

---

## Cron Job

File: `cron/cron.php` — bisa dipanggil lewat CLI maupun URL, dengan parameter job:

```bash
php cron/cron.php          # jalankan semua job
php cron/cron.php sync     # sinkronisasi layanan dari provider
php cron/cron.php orders   # update status order dari provider
php cron/cron.php refills  # update status refill
php cron/cron.php monitor  # sinkronisasi profil/saldo provider
php cron/cron.php payments # batalkan deposit kedaluwarsa
php cron/cron.php cleanup  # bersih-bersih berkala
```

Contoh crontab — jalankan semua job tiap 5 menit:

```cron
*/5 * * * * php /path/ke/panel/cron/cron.php
```

---

## Catatan

- Panel ini adalah aplikasi PHP native satu bundle: tidak ada proses build, semua file yang ada di repo ini adalah file yang berjalan di server.
- Seluruh kredensial dibaca dari environment variable bila tersedia, jadi untuk produksi cukup set ENV di server tanpa mengubah kode.
