# Asset API

Endpoint **baca-saja** atas register aset Sendigs, untuk dikonsumsi aplikasi ITAM.
Tidak ada endpoint tulis: ITAM tidak dapat mengubah data Sendigs melalui API ini.

## Konfigurasi

Buat satu file `application/config/asset_api.php` di setiap server. Git mengabaikan
file ini, jadi buat secara terpisah saat deployment pertama dan pertahankan saat
update. Jika sebelumnya memakai konfigurasi modul, hapus salinan lama
`application/modules/asset_api/config/asset_api.php` karena HMVC memuatnya lebih dulu.

Contoh untuk produksi (ganti token dan IP contoh dengan nilai milik server ITAM):

```php
<?php if (!defined('BASEPATH')) { exit('No direct script access allowed'); }

$config['asset_api_token']            = '';
$config['asset_api_allowed_ip']       = array('203.0.113.10');
$config['asset_api_require_https']    = TRUE;
$config['asset_api_default_per_page'] = 50;
$config['asset_api_max_per_page']     = 200;
```

Gunakan token berbeda di setiap server. Daftar IP kosong mengizinkan semua IP.
Pastikan server web memblokir akses langsung ke direktori `application/`.

Membuat token:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

**Token kosong atau kurang dari 32 karakter berarti API mati** dan menjawab `503`
untuk semua permintaan. Ini disengaja — kalau konfigurasi belum diisi, lebih baik
tertutup daripada terbuka.

## Autentikasi

Kirim token pada header `Authorization`:

```
Authorization: Bearer <asset_api_token>
```

Pemeriksaannya berurutan: konfigurasi siap, lalu HTTPS, lalu IP, lalu token.
Perbandingan token memakai `hash_equals` agar waktu eksekusi tidak membocorkan
kecocokan sebagian.

Header `X-Forwarded-For` dan `X-Forwarded-Proto` **tidak dipercaya**, karena
siapa pun bisa mengirimnya. Kalau aplikasi berada di belakang reverse proxy,
atur `proxy_ips` pada `application/config/config.php` dan pastikan proxy
meneruskan IP asli ke `REMOTE_ADDR`.

## Endpoint

| Metode | Path | Hasil |
|---|---|---|
| GET | `/asset_api` | Ringkasan endpoint |
| GET | `/asset_api/assets` | Daftar aset, berhalaman |
| GET | `/asset_api/assets/{kd_asset}` | Satu aset |
| GET | `/asset_api/categories` | Kategori aset untuk pemetaan |

Parameter untuk daftar: `page` (default 1) dan `per_page` (default 50, maksimum 200).
Nilai tidak masuk akal dikembalikan ke default alih-alih menimbulkan error.

`kd_asset` juga bisa dikirim sebagai query string bila path menyulitkan:
`/asset_api/assets?kd_asset=AST-100202301-03-00701`

### Penyusutan dan pelepasan per aset

- GET /asset_api/depreciation/{kd_asset}?period=2026-03
- GET /asset_api/disposals/{kd_asset}?period=2026-03

Keduanya menerima kode lewat path atau parameter kd_asset. Tanpa period,
API memakai bulan server. Format YYYY-MM. Kode kosong atau periode salah
menghasilkan 400, aset di luar register (deleted selain N) menghasilkan 404.
Respons memakai schema 1 dan meta.count 1 untuk satu aset. Field kd_asset
dan periode ada di kedua respons.

**Penyusutan** mengikuti laporan Asset_model per akhir bulan. Riwayat berisi
periode, nilai_susut (rupiah) dan sudah_dijurnal (boolean) untuk setiap baris
Y atau N hingga bulan pilihan. Field akumulasi_penyusutan
hanya menjumlahkan Y. Field penyusutan_belum_dijurnal menjumlahkan N.
Field periode_penyusutan_terakhir berisi periode Y terbaru atau null.
Field nilai_buku dihitung dari nilai perolehan dikurangi akumulasi
jurnal. Sebelum perolehan, biaya perolehan pada laporan bernilai nol.
Jika tanggal atau nilai perolehan tidak tersedia, nilai buku dapat bernilai null.
Periode mengacu pada bulan beban dan menggunakan status jurnal saat permintaan.

**Pelepasan** memakai status_disposal dan tgl_disposal sesuai indikator laporan.

- dilepas jika deleted_date sudah tercapai dan ada jadwal berflag L.
  Tanggal dikirim dalam format YYYY-MM-DD.
- belum_dilepas jika tanggal masih di masa depan atau kedua indikator kosong.
- perlu_verifikasi jika hanya satu indikator tersedia sampai bulan tersebut.
  Jangan menonaktifkan aset otomatis pada status ini.

Tanggal bernilai null selain saat dilepas. Status ini menunjukkan pelepasan
di register, tanpa menjamin jurnal pelepasan sudah dibuat. Nilai disposal_rp
pada master aset tetap berarti nilai residu. Respons 404 tidak membuktikan pelepasan.

### Contoh

```bash
TOKEN=...
BASE=https://contoh-host/asset_api

curl -sS -H "Authorization: Bearer $TOKEN" "$BASE/assets?page=1&per_page=50"
curl -sS -H "Authorization: Bearer $TOKEN" "$BASE/assets/AST-100202301-03-00701"
curl -sS -H "Authorization: Bearer $TOKEN" "$BASE/categories"
```

### Bentuk jawaban

Setiap jawaban memakai envelope yang sama dengan **lima kunci yang selalu ada**,
sehingga klien bisa langsung bercabang pada `success` tanpa memeriksa keberadaan
field lain:

| Kunci | Selalu ada | Keterangan |
|---|---|---|
| `success` | ya | `true` atau `false` |
| `schema` | ya | Versi bentuk payload |
| `data` | ya | Isi jawaban; `null` saat gagal |
| `meta` | ya | Objek, minimal memuat `count` |
| `error` | ya | `null` saat berhasil |

Berhasil — daftar aset, `data` berupa array:

```json
{
  "success": true,
  "schema": 1,
  "data": [
    {
      "kd_asset": "AST-100202301-03-00701",
      "nm_asset": "Laptop Advan 360 Stylush",
      "category_id": 3,
      "nm_category": "PERALATAN KELOMPOK 1",
      "tgl_perolehan": "2023-01-31",
      "nilai_asset": 6488700,
      "depresiasi_tahun": 4,
      "qty": 1,
      "asset_ke": 1,
      "kdcab": "100",
      "lokasi_asset": "0",
      "cost_center": null,
      "id_company": "1",
      "nm_company": null,
      "merk": "Advan",
      "no_seri": "00012",
      "rentang_ukur": null,
      "resolusi": null,
      "lokasi_fisik": "Lab 1",
      "operator_default": null,
      "deskripsi_alat": "Laptop",
      "keterangan": null,
      "utilitas_per_hari": 12,
      "hari_per_tahun": 250,
      "disposal_persen": 12.5,
      "disposal_rp": 811088,
      "target_utilitas": 12000,
      "dasar_susut": 5677612
    }
  ],
  "meta": { "total": 93, "page": 1, "per_page": 50, "last_page": 2, "count": 50 },
  "error": null
}
```

Pada `GET assets/{kd_asset}` isi `data` berupa **objek**, bukan array, dan
`meta.count` bernilai 1.

Gagal — bentuknya sama di semua endpoint:

```json
{
  "success": false,
  "schema": 1,
  "data": null,
  "meta": { "count": 0 },
  "error": { "status": 404, "code": "not_found", "message": "Aset tidak ditemukan." }
}
```

`error.code` adalah kode mesin yang stabil — pakai ini untuk bercabang di kode,
bukan `error.message` yang bisa berubah kalimatnya.

| Status | `error.code` | Sebab |
|---|---|---|
| 200 | — | Berhasil |
| 401 | `unauthorized` | Token tidak ada, bukan Bearer, atau tidak cocok |
| 403 | `forbidden` | Bukan HTTPS, atau IP di luar daftar |
| 404 | `not_found` | `kd_asset` tidak ditemukan |
| 503 | `service_unavailable` | `asset_api_token` belum diisi di host |

Kode sengaja dibuat kasar dan tidak menyebut pemeriksaan mana yang gagal, supaya
tidak memberi petunjuk kepada pemanggil yang tidak berhak. Rincian lengkapnya
tercatat di log server.

`schema` dinaikkan bila ada perubahan yang memutus klien. Penambahan field baru
tidak menaikkannya, jadi sisi ITAM sebaiknya mengabaikan field yang tidak dikenal.

## Field aset untuk ITAM

Pastikan tabel `asset` sudah memiliki 11 kolom pada
[`asset_details.sql`](../asset/migrations/asset_details.sql) sebelum deployment.
Jalankan migrasi hanya jika kolom tersebut belum ada. Sertakan juga
`application/libraries/Asset_depreciation.php` untuk perhitungan residu.

Daftar dan detail mengembalikan field yang sama. Gunakan `kd_asset` sebagai
identitas per unit. `qty` menyimpan jumlah pembelian awal dan `asset_ke` nomor unit.

- `merk`, `no_seri`, `rentang_ukur`, `resolusi`, `lokasi_fisik`, `operator_default`,
  `deskripsi_alat` dan `keterangan` berupa teks atau `null`. Nol di awal nomor
  seri dipertahankan. Gunakan `lokasi_fisik` untuk lokasi yang diisi pada form.
  Field lama `lokasi_asset` tetap tersedia dan dapat bernilai `"0"`.
- `target_utilitas` adalah jumlah tes selama masa manfaat, yaitu
  `utilitas_per_hari × hari_per_tahun × depresiasi_tahun`.
- `disposal_persen` adalah angka persen. `disposal_rp` adalah nilai residu per
  unit yang dibulatkan ke rupiah penuh. `dasar_susut` adalah selisih antara
  `nilai_asset` dan `disposal_rp`.
- Nilai hitung menjadi `null` jika input yang diperlukan kosong. Angka nol
  tetap bernilai nol.

## Contoh pemakaian di ITAM (Laravel)

```php
// config/services.php
'sendigs_asset' => [
    'url'   => env('SENDIGS_ASSET_API_URL'),   // https://host/asset_api
    'token' => env('SENDIGS_ASSET_API_TOKEN'),
],
```

```php
use Illuminate\Support\Facades\Http;

$client = Http::withToken(config('services.sendigs_asset.token'))
    ->acceptJson()
    ->timeout(20)
    ->retry(3, 500);

$page = 1;
do {
    $response = $client->get(config('services.sendigs_asset.url').'/assets', [
        'page'     => $page,
        'per_page' => 200,
    ])->throw()->json();

    if (! ($response['success'] ?? false)) {
        throw new RuntimeException($response['error']['message'] ?? 'Asset API gagal');
    }

    foreach ($response['data'] as $asset) {
        // Cocokkan kd_asset dan hindari menimpa data ITAM dengan nilai kosong.
    }

    $page++;
} while ($page <= $response['meta']['last_page']);
```


## Menguji lewat Postman

### 1. Jalankan server yang menunjuk ke folder ini

Penting: server `php -S` tanpa `-t` melayani direktori tempat ia dinyalakan,
jadi pastikan docroot-nya benar — kalau salah, modul ini tidak akan ditemukan
dan Postman menerima 404 dari CodeIgniter.

```bash
cd /path/ke/sendigs_finance
php -S 127.0.0.1:8915 -t . application/modules/asset_api/dev_router.php
```

`dev_router.php` meniru rewrite `.htaccess` ke `index.php`, sehingga URL bersih
seperti `/asset_api/assets` berfungsi. Tanpa router, PHP built-in server
menolak URL semacam itu dengan 403.

Untuk memastikan docroot-nya benar, buka
`http://127.0.0.1:8915/application/modules/asset_api/README.md` — harus 200.

### 2. Siapkan token lokal

Gunakan file `application/config/asset_api.php` seperti pada bagian Konfigurasi.
Isi token khusus lokal, lalu gunakan pengaturan berikut untuk server HTTP lokal.

```php
$config['asset_api_allowed_ip']    = array('127.0.0.1', '::1');
$config['asset_api_require_https'] = FALSE;
```

### 3. Impor koleksi

Postman → **Import** → pilih `application/modules/asset_api/postman_collection.json`.

Lalu buka tab **Variables** pada koleksi dan isi:

| Variabel | Contoh |
|---|---|
| `baseUrl` | `http://127.0.0.1:8915/asset_api` |
| `token` | token dari langkah 2 |
| `kdAsset` | `AST-100202301-03-00701` |

Autentikasi Bearer sudah disetel di tingkat koleksi, jadi tiap request
mewarisinya — tidak perlu menambah header manual.

### 4. Jalankan

Mulai dari **Ringkasan endpoint**; kalau 200, token sudah benar. Lanjut ke
request lain, atau pakai **Run collection** untuk menjalankan semuanya sekaligus.

Koleksi ini memuat dua request negatif — tanpa token dan token salah — yang
keduanya harus menghasilkan 401. Keduanya sengaja disertakan supaya terbukti
endpoint benar-benar tertutup, bukan hanya bisa diakses.

Hasil yang diharapkan:

| Request | Status |
|---|---|
| Ringkasan endpoint | 200 |
| Daftar aset | 200 |
| Satu aset | 200 |
| Kategori aset | 200 |
| Tanpa token | 401 |
| Token salah | 401 |

Bila semua 403, periksa `asset_api_require_https` — bernilai TRUE sementara
Anda memanggil lewat http. Bila semua 503, token belum terisi. Bila 404 dari
CodeIgniter, docroot server salah folder.
## Menjalankan tes

Mengikuti konvensi modul lain di aplikasi ini: skrip mandiri, tanpa database.

```bash
php application/modules/asset_api/tests/auth_test.php
php application/modules/asset_api/tests/presenter_test.php
```

Keduanya mencetak `OK` bila lulus dan melempar `RuntimeException` bila gagal.

## Berkas

| Berkas | Isi |
|---|---|
| `controllers/Asset_api.php` | Controller tipis: izin, query, serahkan ke presenter |
| `application/config/asset_api.php` | Konfigurasi per server (diabaikan Git) |
| `libraries/Asset_api_auth.php` | Pemeriksa izin, logika murni |
| `libraries/Asset_api_presenter.php` | Pembentuk payload, logika murni |

Dua library berada di `application/libraries/` karena di situ letak library
bersama pada aplikasi ini, mengikuti pola `Asset_import.php`.
