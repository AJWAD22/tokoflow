# Progress TokoFlow

## Tahap 1 - Fondasi Proyek

Tahap 1 menyiapkan kerangka aplikasi Android dan REST API. Belum ada fitur POS
atau fitur bisnis.

### Yang sudah dibuat

#### Flutter (`mobile/`)

- Project Flutter khusus platform Android dengan nama aplikasi **TokoFlow**.
- Theme Material 3 dasar.
- Routing sederhana dari Splash ke Home.
- Halaman Splash dan placeholder Home.
- `ApiService` sederhana berbasis pustaka bawaan Dart, tanpa package HTTP
  tambahan.
- Base URL API yang dapat diganti dengan `--dart-define`.
- Izin internet Android dan dukungan HTTP lokal untuk development.

Base URL default untuk emulator Android adalah:

```text
http://10.0.2.2:8000/api
```

Untuk perangkat fisik, ganti dengan alamat IP komputer pada jaringan lokal:

```powershell
flutter run --dart-define=API_BASE_URL=http://192.168.1.10:8000/api
```

#### Laravel (`backend/`)

- Project Laravel 13 sebagai REST API.
- Route `GET /api/health` dengan response:

  ```json
  {
    "success": true,
    "message": "TokoFlow API is running"
  }
  ```

- CORS untuk path `api/*`.
- Konfigurasi MySQL melalui `.env`.
- `.env.example` tanpa password database.
- Feature test untuk health endpoint.

Laravel masih menyertakan migration bawaan framework. Tidak ada migration atau
tabel bisnis TokoFlow yang ditambahkan pada tahap ini.

### Struktur proyek

```text
pos/
├── mobile/
│   ├── android/
│   ├── lib/
│   │   ├── core/
│   │   ├── models/
│   │   ├── services/
│   │   ├── screens/
│   │   ├── widgets/
│   │   └── main.dart
│   └── test/
├── backend/
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── routes/
│   │   ├── api.php
│   │   └── web.php
│   └── tests/
├── docs/
│   └── progress.md
└── README.md
```

### Menyiapkan database MySQL

Masuk ke MySQL menggunakan prompt password agar password tidak tersimpan di
command history:

```powershell
mysql --user=root --password
```

Lalu buat database tanpa menghapus database lain:

```sql
CREATE DATABASE IF NOT EXISTS tokoflow
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
```

Isi nilai `DB_USERNAME` dan `DB_PASSWORD` hanya di `backend/.env`. File `.env`
diabaikan Git dan tidak boleh di-commit. Jangan menaruh password asli di
`.env.example`.

Health endpoint tidak memerlukan migration. Karena itu migration MySQL belum
perlu dijalankan pada Tahap 1.

### Menjalankan backend

```powershell
cd backend
composer install
php artisan key:generate
php artisan serve --host=0.0.0.0 --port=8000
```

Pada terminal lain, cek endpoint:

```powershell
Invoke-RestMethod http://127.0.0.1:8000/api/health
```

### Menjalankan Flutter

Pastikan emulator Android atau perangkat fisik sudah aktif:

```powershell
cd mobile
flutter pub get
flutter run
```

Pengecekan statis dan test dapat dijalankan dengan:

```powershell
flutter analyze
flutter test
```

### Belum dibuat

- Autentikasi.
- Produk, transaksi, stok, pegawai, laporan, retur, dan promo.
- Tabel dan migration bisnis.
- Integrasi UI dengan endpoint backend selain service HTTP dasar.
- Konfigurasi deployment/production.

Tahap 1 selesai dan dilanjutkan ke Tahap 2.

## Tahap 2 - Auth dan Profil Toko Dasar

Tahap 2 menambahkan autentikasi token untuk satu owner dengan satu bisnis dan
menghubungkan alur autentikasi Flutter ke Laravel API.

### Backend yang dibuat

- Model `Business` dengan relasi `User hasOne Business` dan
  `Business belongsTo User`.
- Register owner dan bisnis dalam satu transaksi database.
- Login menggunakan pemeriksaan password hash Laravel.
- Token API menggunakan Laravel Sanctum.
- Logout hanya menghapus token yang sedang digunakan.
- Endpoint profil owner dan profil toko dasar.
- Format response JSON memakai `success`, `message`, dan `data`.
- Response authentication dan validation error dalam format JSON sederhana.

### Migration

Migration berikut telah dijalankan pada database MySQL `tokoflow`:

- `0001_01_01_000000_create_users_table.php` (bawaan Laravel)
- `0001_01_01_000001_create_cache_table.php` (bawaan Laravel)
- `0001_01_01_000002_create_jobs_table.php` (bawaan Laravel)
- `2026_08_22_180145_create_personal_access_tokens_table.php` (Sanctum)
- `2026_08_22_180200_create_businesses_table.php`

Tabel `businesses` memiliki `owner_id` unik agar satu owner hanya memiliki satu
bisnis. Tidak ada migration produk atau fitur POS lain.

### Endpoint API

| Method | Endpoint | Authentication | Keterangan |
| --- | --- | --- | --- |
| `POST` | `/api/register` | Tidak | Membuat owner, bisnis, dan token |
| `POST` | `/api/login` | Tidak | Login dan membuat token |
| `POST` | `/api/logout` | Bearer token | Menghapus token aktif |
| `GET` | `/api/me` | Bearer token | Mengambil owner dan bisnis |
| `GET` | `/api/business` | Bearer token | Mengambil profil toko |
| `PUT` | `/api/business` | Bearer token | Memperbarui profil toko |

Contoh register:

```json
{
  "name": "Owner",
  "email": "owner@example.com",
  "password": "password",
  "password_confirmation": "password",
  "business_name": "Toko Berkah"
}
```

Contoh login:

```json
{
  "email": "owner@example.com",
  "password": "password"
}
```

Untuk request terproteksi, kirim token hasil register/login:

```text
Authorization: Bearer <token>
Accept: application/json
```

### Flutter yang dibuat

- Halaman Login dan Register yang terhubung ke Laravel API.
- Splash membaca token lokal dan memvalidasinya melalui `/api/me`.
- Token tidak valid dihapus sebelum diarahkan ke Login.
- Gangguan koneksi pada Splash menampilkan pesan dan tombol coba lagi.
- Home menampilkan nama toko, nama owner, email, dan tombol Logout.
- Loading dan error message sederhana pada form dan Logout.
- Base URL tetap terpusat di `lib/services/api_config.dart`.
- Token disimpan dengan `flutter_secure_storage`.

Base URL default Android Emulator:

```text
http://10.0.2.2:8000/api
```

Untuk perangkat fisik gunakan IP komputer:

```powershell
flutter run --dart-define=API_BASE_URL=http://192.168.1.10:8000/api
```

### Package baru

- Backend: `laravel/sanctum` `v4.3.3`.
- Flutter: `flutter_secure_storage` `^11.0.0`.

Tidak ada package HTTP tambahan; koneksi API tetap menggunakan `HttpClient`
bawaan Dart.

### Menjalankan Tahap 2

Backend:

```powershell
cd D:\Project\pos\backend
php artisan serve --host=0.0.0.0 --port=8000
```

Flutter:

```powershell
cd D:\Project\pos\mobile
flutter run
```

Test:

```powershell
cd D:\Project\pos\backend
php artisan test

cd D:\Project\pos\mobile
flutter analyze
flutter test
```

### Belum dibuat setelah Tahap 2

- UI untuk mengedit profil toko (endpoint API sudah tersedia).
- Verifikasi email dan lupa password.
- Multi-device/session management selain token aktif saat logout.
- Produk, transaksi, stok, pegawai, role, laporan, promo, retur, dan supplier.
- Fitur POS lainnya dan konfigurasi deployment production.

Tahap 2 selesai dan dilanjutkan ke Tahap 3.

## Tahap 3 - Pegawai, Role, dan Permission Fleksibel

Tahap 3 menambahkan pegawai pada bisnis, role buatan owner, daftar permission
sistem tetap, serta pembatasan endpoint pengelolaan agar hanya dapat diakses
owner dari bisnis yang sama.

### Migration baru

Migration berikut telah dijalankan secara normal pada MySQL `tokoflow` dalam
batch 2:

- `2026_08_23_000100_create_roles_table.php`
- `2026_08_23_000200_create_role_permissions_table.php`
- `2026_08_23_000300_create_business_user_table.php`

Struktur penting:

- Nama role unik dalam satu bisnis.
- `role_permissions` menyimpan permission tetap yang dipilih untuk setiap role.
- `business_user` menghubungkan satu user pegawai ke satu business dan satu
  role, serta menyimpan status `is_active`.
- Owner tetap ditentukan oleh `businesses.owner_id` dan tidak membutuhkan role
  atau membership pegawai.

### Sistem role dan permission

Owner selalu memperoleh permission wildcard `*`. Pegawai memperoleh permission
dari role yang terhubung ke membership bisnisnya.

Permission sistem yang tersedia:

```text
dashboard.view
employees.view
employees.create
employees.edit
employees.delete
roles.view
roles.create
roles.edit
roles.delete
business.view
business.edit
```

Permission baru tidak dapat dibuat melalui API. Nilai permission divalidasi
terhadap katalog tetap aplikasi. Tidak ada package role/permission eksternal.

### Endpoint baru

Semua endpoint berikut membutuhkan Bearer token dan akses owner:

| Method | Endpoint | Keterangan |
| --- | --- | --- |
| `GET` | `/api/employees` | Daftar pegawai bisnis owner |
| `POST` | `/api/employees` | Membuat pegawai dan membership |
| `GET` | `/api/employees/{id}` | Detail pegawai dalam bisnis yang sama |
| `PUT` | `/api/employees/{id}` | Edit data, role, dan status pegawai |
| `DELETE` | `/api/employees/{id}` | Menonaktifkan pegawai dan mencabut token |
| `GET` | `/api/roles` | Daftar role bisnis owner |
| `POST` | `/api/roles` | Membuat role dan memilih permission |
| `GET` | `/api/roles/{id}` | Detail role dalam bisnis yang sama |
| `PUT` | `/api/roles/{id}` | Edit role dan permission |
| `DELETE` | `/api/roles/{id}` | Menghapus role yang tidak sedang dipakai |
| `GET` | `/api/permissions` | Daftar permission sistem |

`POST /api/login` sekarang juga menerima pegawai aktif. `GET /api/me`
memberikan `is_owner`, role, permission, dan business yang sesuai. Pegawai
nonaktif tidak dapat login.

### Authorization dan keamanan

- Endpoint pegawai, role, dan permission memakai middleware `owner` setelah
  middleware `auth:sanctum`.
- Semua pencarian employee dan role dibatasi dengan ID bisnis owner yang sedang
  login.
- Role bisnis lain ditolak ketika dipakai untuk membuat atau mengedit pegawai.
- Password pegawai di-hash oleh cast model `User` yang sama dengan owner.
- Owner tidak dapat dihapus melalui endpoint pegawai.
- `DELETE employee` dipilih sebagai penonaktifan, bukan penghapusan record user,
  agar aman untuk data historis pada tahap berikutnya.
- Role yang masih dipakai pegawai aktif maupun nonaktif tidak dapat dihapus.
- Penonaktifan pegawai mencabut seluruh token Sanctum milik pegawai tersebut.

### Perubahan Flutter

- Home menampilkan menu **Pegawai** dan **Role & Hak Akses** hanya untuk owner.
- Home pegawai menampilkan nama role dan tidak menampilkan menu pengelolaan.
- Halaman daftar, tambah, dan edit pegawai.
- Pilihan role dan kontrol status aktif/nonaktif pegawai.
- Aksi aman untuk menonaktifkan pegawai.
- Halaman daftar, tambah, dan edit role.
- Pemilihan permission menggunakan checkbox.
- Penghapusan role menampilkan error API jika role masih digunakan.
- Seluruh request memakai base URL dan token dari service yang sudah ada.

Tidak ada package Flutter baru pada Tahap 3.

### Hasil test

- `php artisan test`: 12 test, 42 assertion, seluruhnya lulus.
- `flutter analyze`: tidak ada issue.
- `flutter test`: seluruh test lulus.
- Semua delapan migration berstatus `Ran` pada MySQL `tokoflow`.

Test backend Tahap 3 mencakup:

- Owner membuat role.
- Owner membuat pegawai.
- Pegawai login dan menerima role/permission.
- Pegawai ditolak saat mengelola role atau pegawai.
- Isolasi data dan role antar-business.
- Owner tidak dapat dihapus melalui endpoint pegawai.

### Belum dibuat setelah Tahap 3

- Produk, transaksi, stok, laporan, retur, promo, dan supplier.
- Shift, absensi, approval, payroll, dan activity log.
- UI edit profil toko dari Tahap 2.
- Permission middleware generik untuk seluruh fitur masa depan.
- Default role otomatis; owner membuat role secara manual agar fondasi tetap
  sederhana.
- Konfigurasi deployment production.

Tahap 3 selesai dan dilanjutkan ke Tahap 4.

## Tahap 4 - Master Produk, Kategori, dan Satuan

Tahap 4 menambahkan master barang dan jasa yang terisolasi per bisnis. Tahap ini
belum membuat sistem inventory atau transaksi.

### Migration baru

Migration berikut telah dijalankan secara normal pada MySQL `tokoflow` dalam
batch 3:

- `2026_08_23_010100_create_categories_table.php`
- `2026_08_23_010200_create_units_table.php`
- `2026_08_23_010300_create_products_table.php`

Semua sebelas migration proyek berstatus `Ran`.

### Struktur produk

Produk selalu memperoleh `business_id` dari user yang terautentikasi, bukan
dari request client. Field produk meliputi:

- kategori dan satuan opsional;
- nama, SKU, dan barcode;
- tipe `product` atau `service`;
- harga modal dan harga jual `DECIMAL(15,2)`;
- konfigurasi `track_stock`;
- batas `minimum_stock` `DECIMAL(15,3)`;
- status aktif dan deskripsi.

SKU dan barcode unik hanya dalam bisnis yang sama. Produk dari bisnis berbeda
boleh menggunakan SKU atau barcode yang sama.

### Keputusan inventory penting

Tabel `products` **tidak memiliki** kolom `stock`, `current_stock`, atau jumlah
stok aktual lainnya. Tahap 4 hanya menyimpan pilihan `track_stock` dan ambang
`minimum_stock`.

Jumlah serta perubahan stok akan dibuat sebagai sistem terpisah pada Tahap 5,
sehingga riwayat dapat menjelaskan alasan perubahan seperti penjualan, barang
rusak, atau barang masuk. Tipe `service` selalu dinormalisasi menjadi
`track_stock=false` dan `minimum_stock=null`.

### Permission baru

```text
products.view
products.create
products.edit
products.delete
categories.view
categories.manage
units.view
units.manage
```

Middleware `permission` melakukan pengecekan sederhana terhadap permission role.
Owner selalu lolos karena memiliki akses wildcard `*`.

### Endpoint kategori

| Method | Endpoint | Permission |
| --- | --- | --- |
| `GET` | `/api/categories` | `categories.view` |
| `POST` | `/api/categories` | `categories.manage` |
| `PUT` | `/api/categories/{id}` | `categories.manage` |
| `DELETE` | `/api/categories/{id}` | `categories.manage` |

Kategori yang masih digunakan produk tidak dapat dihapus.

### Endpoint satuan

| Method | Endpoint | Permission |
| --- | --- | --- |
| `GET` | `/api/units` | `units.view` |
| `POST` | `/api/units` | `units.manage` |
| `PUT` | `/api/units/{id}` | `units.manage` |
| `DELETE` | `/api/units/{id}` | `units.manage` |

Satuan yang masih digunakan produk tidak dapat dihapus. Konversi satuan belum
dibuat.

### Endpoint produk

| Method | Endpoint | Permission |
| --- | --- | --- |
| `GET` | `/api/products` | `products.view` |
| `POST` | `/api/products` | `products.create` |
| `GET` | `/api/products/{id}` | `products.view` |
| `PUT` | `/api/products/{id}` | `products.edit` |
| `DELETE` | `/api/products/{id}` | `products.delete` |
| `GET` | `/api/products/barcode/{barcode}` | `products.view` |

Daftar produk mendukung:

```text
?search=aqua
?category_id=1
?type=product
?active=true
```

Pencarian mencakup nama, SKU, dan barcode. `DELETE` menonaktifkan produk melalui
`is_active=false` dan tidak menghapus record secara permanen.

### Keamanan dan isolasi

- Semua query category, unit, dan product terscope ke bisnis user login.
- Category atau unit bisnis lain ditolak saat dipasang ke produk.
- Business ID dari request tidak digunakan.
- Harga dan minimum stock divalidasi tidak negatif.
- Barcode serta SKU divalidasi unik per bisnis.
- Pegawai hanya dapat menjalankan endpoint yang permission-nya dimiliki.
- Tidak ada credential di-hardcode atau package authorization besar.

### Perubahan Flutter

- Menu Produk tampil untuk owner atau user dengan `products.view`.
- Menu Kategori dan Satuan tampil mandiri berdasarkan permission view masing-masing.
- Daftar produk dengan pencarian nama, SKU, dan barcode.
- Form tambah/edit produk atau jasa.
- Input kategori, SKU, barcode, satuan, harga modal, harga jual, deskripsi, dan
  status aktif.
- Konfigurasi lacak stok dan stok minimum hanya tampil untuk barang.
- Jasa otomatis mematikan konfigurasi tracking stok.
- Produk dapat dinonaktifkan tanpa penghapusan permanen.
- Kategori dan satuan dikelola melalui layar reusable dan dialog sederhana.
- Error API ditampilkan ketika kategori/satuan masih digunakan produk.

Tidak ada package Flutter baru dan tidak ada scanner kamera pada Tahap 4.

### Hasil test

- `php artisan test`: 22 test, 68 assertion, seluruhnya lulus.
- `flutter analyze`: tidak ada issue.
- `flutter test`: seluruh test lulus.
- 32 route API terverifikasi dengan middleware Sanctum dan permission terkait.

Test Tahap 4 mencakup pembuatan kategori, satuan, dan produk; uniqueness barcode
serta SKU per bisnis; isolasi bisnis; akses pegawai; normalisasi jasa; dan
pencarian barcode.

### Belum dibuat setelah Tahap 4

- Jumlah stok aktual dan riwayat pergerakan stok.
- Stok masuk/keluar, penyesuaian, barang rusak, dan penerimaan barang.
- Supplier, purchase order, dan pembelian.
- Scanner kamera.
- Transaksi kasir, cart, diskon, promo, bonus, dan retur.
- Laporan, shift, serta fitur operasional lainnya.
- Varian produk kompleks dan konversi multi-satuan.

Tahap 4 selesai dan dilanjutkan ke Tahap 5.

## Tahap 5 - Inventory / Stok

Tahap 5 menambahkan pencatatan jumlah stok dan riwayat setiap perubahannya.
Jumlah stok tidak disimpan pada tabel `products`; stok aktual berada di tabel
`inventories`, sedangkan audit perubahan berada di `stock_movements`.

### Migration baru

Migration berikut telah dijalankan secara normal pada MySQL `tokoflow` dalam
batch 4:

- `2026_08_23_020100_create_inventories_table.php`
- `2026_08_23_020200_create_stock_movements_table.php`

Semua tiga belas migration proyek berstatus `Ran`. Migration inventory juga
membuat saldo awal nol untuk produk lama yang menggunakan `track_stock=true`.

### Struktur inventory

Tabel `inventories` memiliki satu record per pasangan bisnis dan produk dengan
quantity `DECIMAL(15,3)`. Produk baru yang melacak stok otomatis memperoleh
inventory bersaldo nol.

Tabel `stock_movements` menyimpan:

- bisnis, produk, dan user pelaku;
- tipe perubahan;
- `quantity` sebagai delta bertanda;
- saldo sebelum dan sesudah perubahan;
- catatan dan referensi opsional;
- timestamps.

Delta positif menambah stok dan delta negatif mengurangi stok. Tipe movement
yang tersedia adalah `initial`, `stock_in`, `stock_out`, `adjustment`,
`damaged`, `lost`, dan `stock_opname`. Operasi manual tidak boleh menghasilkan
saldo negatif. Produk jasa atau produk dengan `track_stock=false` ditolak oleh
endpoint inventory.

### Konsistensi dan concurrency

Setiap mutasi stok dijalankan dalam database transaction dan mengunci record
inventory dengan `lockForUpdate`. Saldo sebelum, delta, saldo sesudah, user,
serta movement disimpan dalam satu transaksi agar riwayat tetap konsisten.

Perhitungan quantity menggunakan representasi milliunit integer di service
sebelum ditulis sebagai `DECIMAL(15,3)`. Pendekatan ini menghindari masalah
pembulatan floating-point tanpa menambah package baru.

### Permission baru

```text
inventory.view
inventory.stock_in
inventory.stock_out
inventory.adjust
inventory.opname
```

Owner tetap memiliki akses wildcard. Pegawai hanya dapat melihat atau mengubah
stok sesuai permission role yang diberikan.

### Endpoint inventory

| Method | Endpoint | Permission |
| --- | --- | --- |
| `GET` | `/api/inventory` | `inventory.view` |
| `GET` | `/api/inventory/{product}` | `inventory.view` |
| `GET` | `/api/inventory/{product}/movements` | `inventory.view` |
| `POST` | `/api/inventory/{product}/stock-in` | `inventory.stock_in` |
| `POST` | `/api/inventory/{product}/stock-out` | `inventory.stock_out` |
| `POST` | `/api/inventory/{product}/damaged` | `inventory.stock_out` |
| `POST` | `/api/inventory/{product}/lost` | `inventory.stock_out` |
| `POST` | `/api/inventory/{product}/adjust` | `inventory.adjust` |
| `POST` | `/api/inventory/{product}/opname` | `inventory.opname` |

Daftar inventory mendukung pencarian dan filter stok rendah:

```text
?search=aqua
?low_stock=true
```

Payload aksi menggunakan `quantity` dan `note` opsional. Endpoint adjustment
menerima stok akhir yang diinginkan lalu menghitung delta bertanda secara
otomatis. Endpoint opname menerima `actual_quantity` sebagai jumlah fisik aktual
dan menghitung selisih secara otomatis.

### Perubahan Flutter

- Menu Stok tampil untuk owner atau user dengan `inventory.view`.
- Daftar stok dengan pencarian serta filter stok rendah.
- Detail stok menampilkan saldo, stok minimum, status, dan identitas produk.
- Aksi stok masuk, stok keluar, rusak, hilang, adjustment, dan opname tampil
  sesuai permission user.
- Dialog mutasi menyediakan input quantity dan catatan sederhana.
- Riwayat menampilkan tipe, delta, saldo sebelum/sesudah, user, catatan, dan
  waktu perubahan.
- Data detail dan riwayat diperbarui setelah mutasi berhasil.

Tidak ada package Flutter atau Laravel baru pada Tahap 5.

### Hasil test dan verifikasi

- `php artisan migrate`: dua migration Tahap 5 berhasil dijalankan tanpa drop
  database; seluruh 13 migration berstatus `Ran`.
- `php artisan test`: 36 test, 117 assertion, seluruhnya lulus.
- `flutter analyze`: tidak ada issue.
- `flutter test`: seluruh test lulus.
- 41 route API terverifikasi dengan middleware Sanctum dan permission terkait.

Empat belas test backend inventory mencakup saldo awal nol, stok masuk/keluar,
penolakan saldo negatif, rusak, hilang, adjustment, opname, before/after/delta,
pencatatan user, penolakan produk non-tracking, isolasi bisnis, permission, dan
filter stok rendah.

### Belum dibuat setelah Tahap 5

- Kasir, cart, transaksi penjualan, pembayaran, diskon, promo, dan retur.
- Pengurangan stok otomatis akibat penjualan.
- Supplier, purchase order, pembelian, serta penerimaan supplier.
- Transfer stok antar-lokasi dan multi-gudang.
- Laporan inventory dan valuasi stok.
- Scanner kamera, batch/lot, serial number, dan tanggal kedaluwarsa.
- Fitur bisnis lain di luar scope inventory dasar.

Tahap 5 selesai dan dilanjutkan ke Tahap 6.

## Tahap 6 - Kasir dan Transaksi Inti

Tahap 6 menambahkan alur kasir dari pembuatan keranjang sampai checkout lunas.
Transaksi menyimpan snapshot item dan terhubung ke inventory tanpa membuat fitur
promo, retur, refund, atau laporan.

### Migration baru

Migration berikut telah dijalankan secara normal pada MySQL `tokoflow` dalam
batch 5:

- `2026_08_23_030100_add_sale_type_to_stock_movements_table.php`
- `2026_08_23_030200_create_sales_table.php`
- `2026_08_23_030300_create_sale_items_table.php`
- `2026_08_23_030400_create_payments_table.php`

Migration pertama menambahkan tipe movement `sale`. Tiga migration lainnya
membuat header transaksi, snapshot item, dan pembayaran.

### Model dan struktur transaksi

- `Sale` menyimpan business, kasir, invoice, status, subtotal, total, pembayaran,
  kembalian, catatan, serta waktu hold/completed.
- `SaleItem` menyimpan snapshot nama, SKU, harga jual, harga modal, quantity,
  tipe item, dan line total. Perubahan master produk setelah checkout tidak
  mengubah data transaksi lama.
- `Payment` menyimpan metode `cash`, `qris`, atau `transfer`, nominal, dan
  reference opsional.
- Item manual memiliki `product_id=null`, tidak membuat master produk, dan tidak
  memengaruhi inventory.

Status sale adalah `draft`, `held`, `completed`, atau `cancelled`. Payment status
adalah `unpaid` atau `paid`. Invoice menggunakan format
`INV-YYYYMMDD-0001` dan unik per business.

Quantity item menggunakan `DECIMAL(15,3)`, sedangkan seluruh nominal uang
menggunakan `DECIMAL(15,2)`. Field discount tetap nol sebagai persiapan tahap
berikutnya; belum ada engine promo atau UI diskon.

### Permission baru

```text
sales.view
sales.create
sales.change_price
sales.hold
sales.cancel
```

Owner selalu memiliki seluruh permission. Pegawai mengikuti permission role.
Harga item dapat diubah owner atau pegawai dengan `sales.change_price`, tanpa
mengubah harga pada master produk.

### Endpoint transaksi

| Method | Endpoint | Permission |
| --- | --- | --- |
| `GET` | `/api/sales/products` | `sales.create` |
| `GET` | `/api/sales` | `sales.view` |
| `POST` | `/api/sales` | `sales.create` |
| `GET` | `/api/sales/{sale}` | `sales.view` |
| `PUT` | `/api/sales/{sale}` | `sales.create` |
| `POST` | `/api/sales/{sale}/items` | `sales.create` |
| `PUT` | `/api/sales/{sale}/items/{item}` | `sales.create` |
| `DELETE` | `/api/sales/{sale}/items/{item}` | `sales.create` |
| `POST` | `/api/sales/{sale}/hold` | `sales.hold` |
| `POST` | `/api/sales/{sale}/checkout` | `sales.create` |
| `POST` | `/api/sales/{sale}/cancel` | `sales.cancel` |

Daftar transaksi mendukung filter `status`, pencarian invoice, serta date filter
sederhana. Endpoint produk kasir mencari nama, SKU, atau barcode dan hanya
mengembalikan produk aktif dari business user.

### Flow checkout dan inventory

Checkout menjalankan seluruh langkah berikut dalam satu database transaction:

1. lock dan validasi status sale;
2. pastikan terdapat item;
3. hitung ulang line total serta grand total di server;
4. pastikan pembayaran mencukupi total;
5. lock inventory melalui `InventoryService`;
6. validasi ulang dan kurangi stok produk tracking;
7. buat movement `sale` dengan delta negatif, before/after, user, dan referensi
   ke sale;
8. simpan payment dan selesaikan sale.

Jika satu langkah gagal, perubahan stok, movement, payment, dan status transaksi
di-rollback. Menambah item atau menahan transaksi tidak mengurangi stok.
Transaksi completed tidak dapat di-checkout ulang dan tidak dapat dibatalkan.

### Perubahan Flutter

- Menu Kasir untuk user dengan `sales.create`.
- Pencarian produk berdasarkan nama, SKU, dan barcode.
- Keranjang dengan tambah/kurang quantity, edit item, catatan, serta hapus.
- Dialog item manual tanpa membuat master produk.
- Ubah harga hanya tampil aktif sesuai permission.
- Hold transaksi dan daftar Transaksi Ditahan.
- Resume held transaction ke draft.
- Checkout satu metode pembayaran: Tunai, QRIS, atau Transfer.
- Perhitungan kembalian tunai dan dialog transaksi berhasil.
- Riwayat transaksi sederhana dengan pencarian invoice.
- Tampilan struk berisi toko, invoice, waktu, kasir, item, total, pembayaran,
  dan kembalian.

Backend menerima array payment sehingga split payment dapat dikembangkan, tetapi
Flutter Tahap 6 memakai satu payment agar flow tetap sederhana. QRIS dan transfer
hanya metode manual, tanpa payment gateway.

Tidak ada package Flutter atau Laravel baru pada Tahap 6.

### Hasil test

- `php artisan migrate`: empat migration Tahap 6 berhasil dijalankan tanpa drop
  database.
- `php artisan test`: 50 test, 181 assertion, seluruhnya lulus.
- `flutter analyze`: tidak ada issue.
- `flutter test`: seluruh test lulus.
- 52 route API terverifikasi dengan middleware Sanctum dan permission terkait.

Empat belas test transaksi mencakup create sale, snapshot product, item manual,
ubah quantity, permission harga, hold, checkout tunai, pengurangan inventory,
movement sale, rollback saat stok tidak cukup, cancel tanpa perubahan stok,
double checkout, isolasi business, dan permission pegawai.

### Belum dibuat setelah Tahap 6

- Promo otomatis, discount engine, bonus barang, dan loyalty.
- Retur, refund, void completed sale, atau pembalikan stok.
- Hutang/piutang dan pembayaran sebagian.
- Supplier, purchase order, serta pembelian.
- Dashboard, laporan, grafik, dan statistik penjualan.
- Printer thermal, PDF/share struk, serta integrasi QRIS API.
- Multi-cabang dan fitur Tahap 7/8.

Tahap 6 selesai dan dilanjutkan ke Tahap 7.

## Tahap 7 - Diskon, Bonus, Retur, Refund, dan Pengeluaran

Tahap 7 menambahkan penyesuaian nilai transaksi, promo sederhana, pengembalian
barang dan dana, void transaksi salah input, serta pengeluaran operasional.

### Migration baru

Sembilan migration Tahap 7 telah dijalankan normal pada MySQL `tokoflow` dalam
batch 6:

- penambahan movement `return` dan `void`;
- penambahan status sale `voided` beserta alasan/waktu void;
- penambahan item type `bonus`;
- tabel `promotions` dan referensi promo pada sale/sale item;
- tabel `returns` dan `return_items`;
- tabel `expense_categories` dan `expenses`.

Seluruh 26 migration proyek berstatus `Ran` tanpa drop atau wipe database.

### Permission baru

```text
sales.discount
sales.bonus
sales.refund
sales.void
expenses.view
expenses.create
expenses.edit
expenses.delete
```

Owner memiliki akses penuh. Pegawai mengikuti permission role. Pengelolaan
master promo dan kategori pengeluaran dibatasi untuk owner.

### Aturan diskon

Diskon item menerima tipe `percent` atau `amount`, kemudian hasil akhirnya
disimpan sebagai nominal pada `sale_items.discount_amount`. Diskon tidak boleh
negatif atau melampaui nilai quantity dikali unit price.

Diskon transaksi menggunakan endpoint khusus dan disimpan sebagai nominal pada
`sales.discount_total`. Kalkulasi server adalah:

```text
line_total = quantity x unit_price - item_discount
subtotal = jumlah line_total
grand_total = subtotal - transaction_discount
```

Diskon hanya dapat diubah pada sale `draft` atau `held`. Harga master produk
tidak pernah berubah.

### Bonus dan promo

Bonus memakai `item_type=bonus`, tetap menyimpan snapshot product/cost, memiliki
`line_total=0`, dan tetap mengurangi inventory ketika checkout.

Promo mendukung tiga tipe:

- `item_discount`;
- `transaction_discount`;
- `buy_x_get_y`.

Promo diterapkan secara manual dari Kasir melalui endpoint apply-promotions.
Untuk menghindari stacking yang ambigu, hanya promo aktif pertama berdasarkan ID
yang memenuhi syarat yang diterapkan. Menjalankan apply kembali membersihkan efek
promo sebelumnya lebih dahulu. Diskon/bonus hasil promo memiliki referensi
`promotion_id` agar dapat dibedakan dari input manual.

### Retur dan refund

Retur disimpan terpisah pada `returns` dan `return_items`; completed sale tidak
diedit. Retur mendukung sebagian atau penuh, metode refund manual `cash`, `qris`,
`transfer`, atau `other`, serta opsi restock per item.

Nilai refund dihitung dari snapshot nilai bersih item. Diskon transaksi
didistribusikan proporsional menggunakan rasio `grand_total/subtotal`, lalu nilai
retur disesuaikan dengan quantity. Refund item bonus selalu nol. Nilai kumulatif
per item dan seluruh sale dibatasi agar tidak melampaui nilai yang telah dibayar.

Quantity retur memperhitungkan retur completed sebelumnya. Item manual tidak
memengaruhi stok. Produk tracking dengan `restock=true` membuat movement positif
`return` dengan referensi ke return.

### Void transaksi

Void hanya berlaku untuk sale `completed` yang belum pernah diretur, wajib
memiliki alasan, dan hanya dapat dilakukan penuh. Proses mengembalikan stok
produk serta bonus melalui movement `void`, mengubah status menjadi `voided`,
dan tetap mempertahankan sale/payment sebagai jejak historis. Void kedua ditolak.

Retur dan void seluruhnya memakai database transaction serta row locking.

### Pengeluaran

Pengeluaran menyimpan business, user pencatat, kategori opsional, amount
`DECIMAL(15,2)`, deskripsi, dan tanggal. CRUD kategori dan pengeluaran selalu
terscope ke business user.

### Endpoint baru

```text
PUT  /api/sales/{sale}/discount
POST /api/sales/{sale}/bonus
POST /api/sales/{sale}/apply-promotions
POST /api/sales/{sale}/returns
GET  /api/sales/{sale}/returns
GET  /api/returns/{return}
POST /api/sales/{sale}/void

GET|POST      /api/promotions
PUT|DELETE    /api/promotions/{id}

GET|POST      /api/expense-categories
PUT|DELETE    /api/expense-categories/{id}

GET|POST      /api/expenses
GET|PUT|DELETE /api/expenses/{id}
```

Update item sale yang sudah ada juga menerima `discount_type` dan
`discount_value`.

### Perubahan Flutter

- Edit item Kasir mendukung diskon nominal atau persen berdasarkan permission.
- Area total mendukung diskon transaksi dan menampilkan promo terpakai.
- Tombol Bonus memilih produk dan quantity serta menampilkan label BONUS.
- Tombol Terapkan Promo pada Kasir.
- Menu Promo owner dengan list, tambah, edit, aktif/nonaktif untuk tiga tipe.
- Detail transaksi completed memiliki flow Retur/Refund dan Void dengan warning
  serta alasan wajib.
- Retur memilih item, quantity, restock, alasan, dan metode refund; perkiraan
  refund tampil sebelum konfirmasi, lalu nomor retur serta nilai final ditampilkan
  setelah berhasil.
- Menu Pengeluaran menampilkan tanggal, kategori, deskripsi, dan jumlah, dengan
  tambah/edit/hapus sesuai permission.
- Owner dapat menambahkan kategori pengeluaran dari layar Pengeluaran.

Tidak ada package Flutter atau Laravel baru pada Tahap 7.

### Hasil test

- `php artisan migrate`: sembilan migration Tahap 7 berhasil dijalankan.
- `php artisan test`: 70 test, 281 assertion, seluruhnya lulus.
- `flutter analyze`: tidak ada issue.
- `flutter test`: seluruh test lulus.
- 72 route API terverifikasi dengan middleware Sanctum dan permission terkait.

Dua puluh test Tahap 7 mencakup diskon item/transaksi, permission, bonus dan
inventory, tiga tipe promo, retur sebagian/penuh, batas quantity/refund, restock,
refund bonus nol, void dan double-void, CRUD pengeluaran, isolasi business, serta
permission pegawai.

### Belum dibuat setelah Tahap 7

- Dashboard, grafik, statistik, dan laporan lengkap.
- Activity log besar, loyalty, point member, serta hutang/piutang.
- Supplier, purchase order, dan pembelian.
- Printer thermal, PDF/share receipt, dan notifikasi.
- Multi-cabang serta sinkronisasi offline/cloud kompleks.
- Fitur Tahap 8.

Pengerjaan berhenti pada Tahap 7.

## Tahap 8 - Final MVP: Dashboard, Laporan, Audit Log, UX, dan Multi-Cabang Dasar

Tahap 8 menyelesaikan dashboard operasional, laporan manajemen, audit log,
permission baru, pemisahan data per cabang, serta perapihan UX Flutter. Arsitektur
Tahap 1–7 dipertahankan dan tidak ada package Laravel/Flutter baru.

### Migration baru

Tiga migration batch 7 telah dijalankan normal pada MySQL `tokoflow`:

- `2026_08_23_050100_create_branches_and_backfill`: membuat `branches`, membuat
  `Cabang Utama` bagi seluruh business existing, menambah dan mengisi `branch_id`
  pada inventory, stock movement, sale, return, expense, dan membership pegawai;
- `2026_08_23_050200_create_activity_logs_table`: audit log append-only beserta
  index business/tanggal/action;
- `2026_08_23_050300_require_branch_context`: mewajibkan branch context setelah
  backfill selesai.

Verifikasi read-only setelah migration menunjukkan nol business tanpa cabang dan
nol row inventory, sale, return, expense, atau membership tanpa `branch_id`.
Migration lama yang sudah `Ran` tidak diubah. Tidak ada `migrate:fresh`, `db:wipe`,
drop database, atau reset data.

### Multi-cabang dasar

- Business baru otomatis mendapat `Cabang Utama`.
- Owner dapat melihat, menambah, mengedit, dan menonaktifkan cabang. Cabang
  terakhir tidak dapat dinonaktifkan dan cabang historis tidak di-hard-delete.
- Product/category/unit/role tetap master business-wide; inventory unik per
  `branch_id + product_id`.
- Request operasional memakai header pusat `X-Branch-Id`. Backend memvalidasi
  branch owner dan mengabaikan override client bagi pegawai.
- Pegawai aktif terkait tepat satu cabang. Owner dapat memilih semua cabang untuk
  dashboard/laporan, tetapi kasir/stok selalu memakai satu cabang konkret.
- Sale, stock movement, return, void, dan expense selalu memakai branch sumber.
  Return/void tidak menerima branch tujuan dari client.

Endpoint cabang:

```text
GET|POST       /api/branches
GET|PUT|DELETE /api/branches/{branch}
```

### Permission baru

```text
reports.view
reports.profit
activity.view
```

Owner selalu memiliki akses penuh. `reports.view` tanpa `reports.profit` tidak
menerima `gross_profit`, biaya bonus, nilai inventory berdasarkan modal, HPP, atau
harga modal. Dashboard tetap membutuhkan `dashboard.view`.

### Dashboard dan laporan

Endpoint baru:

```text
GET /api/dashboard
GET /api/reports/sales
GET /api/reports/products
GET /api/reports/inventory
GET /api/reports/expenses
GET /api/reports/returns
GET /api/reports/payments
GET /api/reports/profit
```

Dashboard dan laporan mendukung `period=today|week|month`, custom `date_from` /
`date_to`, serta `branch_id` untuk owner. Tanpa branch, owner melihat agregat
semua cabang; pegawai selalu melihat cabangnya.

Dashboard berisi total/count penjualan completed, pengeluaran, refund, stok
menipis, ringkasan metode pembayaran, `net_summary`, dan perkiraan laba hanya
bagi user berizin. `net_summary = sales_total - returns_total - expenses_total`
adalah ringkasan operasional, bukan laba akuntansi resmi.

#### Definisi laba dan snapshot HPP

Laporan laba adalah laporan manajemen sederhana, bukan accounting double-entry:

```text
net_sales    = grand total completed sales - completed refunds
cost_of_goods = jumlah(quantity x sale_items.cost_price snapshot)
                - HPP snapshot item yang diretur
gross_profit = net_sales - cost_of_goods
estimated_profit_after_expenses = gross_profit - expenses
```

Bonus memiliki revenue nol tetapi snapshot cost tetap masuk HPP. Retur mengurangi
revenue dan HPP sesuai quantity yang dikembalikan. Sale voided tidak masuk
revenue/HPP. Harga modal `products.cost_price` saat ini tidak pernah dipakai untuk
menghitung transaksi lama. Perubahan modal Aqua dari Rp3.000 menjadi Rp4.000 tidak
mengubah laba transaksi terdahulu. Harga modal terbaru hanya dipakai pada
`inventory_value = current_quantity × current product cost_price` untuk estimasi
nilai stok saat ini.

### Activity log

`GET /api/activity-logs` tersedia bagi owner atau `activity.view`, terbaru lebih
dahulu, pagination 50, dan mendukung `search`, `action`, `date_from`, `date_to`.
Tidak ada endpoint edit/delete.

Log terintegrasi untuk login, pegawai, role, produk, mutasi stok penting, sale
completed/cancelled/voided, retur, pengeluaran, dan promo. Metadata dibatasi pada
data operasional aman; password, token, dan credential disaring dan tidak dicatat.

### Flutter dan UX

- Placeholder Home diganti dashboard hari ini dengan card penjualan, perkiraan
  laba sesuai permission, transaksi, pengeluaran, refund, dan stok menipis.
- Navigasi diringkas menjadi grid akses cepat yang hanya menampilkan menu berizin.
- Owner memiliki selector `Semua Cabang`/cabang tertentu; operasi kasir dan stok
  otomatis memastikan satu cabang dipilih. Pilihan tersimpan lokal.
- Menu dan screen baru: Laporan, Aktivitas, serta CRUD/nonaktifkan Cabang.
- Form pegawai memiliki pilihan cabang tunggal.
- Laporan memakai card/list, pilihan Hari Ini, 7 Hari, Bulan Ini, dan date range
  picker Flutter bawaan tanpa package chart.
- Error API dibuat ramah untuk koneksi/timeout/401/403/422/500. Status 401
  membersihkan token dan kembali ke Login.
- Format Rupiah dan quantity tetap memakai helper terpusat. Empty state utama
  diperjelas. Tombol checkout/form existing tetap disabled dan menampilkan loading
  selama submit untuk mencegah request ganda.
- Android label `TokoFlow`, application ID `com.tokoflow.tokoflow`, permission
  INTERNET, base URL `--dart-define`, dan cleartext HTTP hanya pada debug manifest.

### Security dan performance review

- Endpoint privat berada dalam middleware Sanctum; owner/permission middleware
  dipasang sesuai fungsi.
- Query selalu bersumber dari `currentBusiness`; `business_id` dan branch tujuan
  tidak dipercaya dari body request.
- Employee tidak dapat mengganti branch lewat header. Return/void memakai branch
  sale asli.
- Checkout, retur, void, dan mutasi inventory tetap transaction/locking sehingga
  perubahan stok atomic.
- Completed/voided transaction tidak dapat diedit bebas; owner tidak dihapus lewat
  employee endpoint.
- Dashboard/laporan melakukan eager loading/agregasi dan activity log eager-load
  user/branch. Index reporting ditambah secara terbatas pada sale, movement,
  expense, dan activity log.
- `.env` tetap di-ignore. `.env.example` tidak berisi password database asli.
  Production wajib `APP_DEBUG=false` dan HTTPS.

### Pengujian dan verifikasi

- `php artisan migrate --force`: tiga migration batch 7 berhasil setelah migration
  menangani kondisi DDL parsial MySQL secara idempotent. Semua 29 migration `Ran`.
- Backfill read-only: seluruh count branch yang kosong = 0.
- `php artisan route:list --path=api`: 86 route API terdaftar.
- Live smoke `GET /api/health`: mengembalikan `success=true` dan pesan
  `TokoFlow API is running` dari PHP server sementara.
- `php artisan test`: 86 test, 383 assertion, seluruhnya lulus.
- `php vendor/bin/pint --test`: lulus.
- Smoke E2E test terisolasi mencakup register owner, role, pegawai, kategori,
  satuan, produk, stok masuk, kasir, diskon, bonus, checkout, retur/restock,
  pengeluaran, dashboard, laporan laba snapshot, dan activity log.
- `flutter analyze`: tidak ada issue.
- `flutter test`: 3 test lulus (session signed-out, navigation berdasarkan
  permission/dashboard, serta format Rupiah/quantity).

### Build APK

Android toolchain telah diperbaiki. NDK `28.2.13676358` tersedia, CMake 3.22.1
terpasang otomatis saat build, dan `compileSdk` dinaikkan ke API 37 karena
merupakan requirement `flutter_secure_storage` 11. Perubahan compile SDK ini
tidak mengubah `minSdk` atau dukungan minimum perangkat.

```text
D:\Project\pos\mobile\build\app\outputs\flutter-apk\app-debug.apk
Ukuran: 159.002.891 byte
```

APK debug dibangun dengan `API_BASE_URL=http://10.0.2.2:8000/api` untuk Android
Emulator. Release build tidak dibuat karena signing production sengaja tidak
di-hardcode; keystore dan password tetap harus berada di luar Git.

### Known limitations / future improvement

- printer thermal dan PDF/share receipt;
- payment gateway/reconciliation QRIS;
- offline synchronization kompleks dan cloud production deployment;
- supplier, purchase order, gudang pusat, dan transfer stok antar cabang;
- loyalty/member;
- hutang/piutang dan accounting double-entry;
- pegawai multi-cabang, harga/promo berbeda per cabang, dan konsolidasi accounting.

Fitur enterprise, payroll, supplier, loyalty, payment gateway, printer thermal,
dan offline sync kompleks sengaja tidak diimplementasikan pada MVP.

Status: TokoFlow MVP Tahap 1-8 selesai. Source, migration, test, dan APK debug
Android telah berhasil diverifikasi.

## Tahap 9 - Audit UI/UX, Responsive Mobile, dan Hardening

### Audit dan perbaikan

- Struktur Tahap 1-8 dipertahankan; tidak ada reset database, migration baru,
  package baru, atau fitur bisnis baru.
- Design system Flutter dirapikan memakai Material 3 bawaan: warna, card, input,
  tombol, radius, snackbar, dan latar kini konsisten.
- Dashboard didesain ulang menjadi header toko, selector cabang, ringkasan
  responsif, akses cepat operasional, dan bagian Kelola Toko. Menu tetap berbasis
  permission dan laba tetap tersembunyi tanpa `reports.profit`.
- Layout dashboard memakai `LayoutBuilder`, `Wrap`, dan `FittedBox` agar aman
  pada HP kecil maupun layar lebar.
- Login memakai card dengan batas lebar, identitas aplikasi, validasi email,
  autofill, submit keyboard, dan tombol tampil/sembunyikan password.
- State loading, error, empty, dan access denied dibuat reusable. Produk,
  pengeluaran, cabang, dan dashboard memakai state dengan retry/CTA yang jelas.
- Konfirmasi ditambahkan untuk logout, menonaktifkan produk/cabang, serta
  menghapus pengeluaran. Harga produk memakai helper Rupiah terpusat.
- API client menyaring error tak terduga agar detail exception internal tidak
  ditampilkan kepada pengguna.
- Guard route Flutter ditambahkan untuk sesi, owner-only, dan permission. Guard
  ini melengkapi middleware Sanctum/permission backend, bukan menggantikannya.

### Data demo lokal

- Pemeriksaan awal menunjukkan database kosong (`users`, `businesses`, dan
  `sales` bernilai 0), sehingga tidak ada akun atau transaksi yang dihapus.
- Dibuat tepat satu owner lokal, satu business `TokoFlow Demo`, dan satu `Cabang
  Utama` melalui model Laravel.
- Password diproses oleh cast `hashed` Laravel. Credential tidak ditulis ke
  source code, README, progress, atau `.env.example`.
- Verifikasi akhir: 1 user, 1 business, 1 branch, email sesuai, dan password
  terdeteksi tersimpan sebagai hash.

### Security dan reliability

- `php artisan route:list` menunjukkan 91 route; endpoint privat tetap memakai
  Sanctum/permission sesuai implementasi Tahap 1-8.
- Isolasi business/cabang, transaksi atomic, locking stok, snapshot HPP, dan
  aturan return/void Tahap 8 tidak diubah.
- `.env.example` tetap tanpa password database. Helper verifikasi sekali pakai
  telah dihapus setelah selesai.
- Public register dipertahankan sebagai fitur fondasi owner Tahap 2; akun pegawai
  tetap dibuat oleh owner dari menu Pegawai.

### Pengujian dan build

```text
php artisan migrate --force : Nothing to migrate
php artisan route:list      : 91 routes
php artisan test            : 86 tests, 383 assertions, passed
php vendor/bin/pint --test  : passed
flutter analyze             : No issues found
flutter test                : 4 tests, all passed
flutter build apk --debug   : succeeded
```

Test Flutter mencakup sesi tanpa token, dashboard/navigation berdasarkan
permission, penyembunyian laba, route guard tanpa sesi, dan helper format.

APK debug Android Emulator:

```text
D:\Project\pos\mobile\build\app\outputs\flutter-apk\app-debug.apk
API_BASE_URL=http://10.0.2.2:8000/api
Ukuran: 180.978.447 byte
```

### Known limitations

- Audit visual pada beberapa ukuran emulator masih perlu dilakukan saat emulator
  aktif; widget test tidak menggantikan uji sentuh nyata.
- Form kompleks lama mempertahankan struktur existing agar logic tetap stabil;
  perombakan besar dan offline sync tidak dilakukan pada Tahap 9.
- Printer thermal, payment gateway, offline synchronization kompleks, supplier,
  purchase order, loyalty/member, hutang/piutang, pegawai multi-cabang, dan cloud
  production deployment tetap di luar scope.

Status: TokoFlow MVP Tahap 1-9 selesai. Source, database lokal demo, seluruh test,
dan APK debug Android telah diverifikasi.

### Penyempurnaan branding berdasarkan referensi UI

- Referensi visual diterapkan sebagai arah desain, bukan sebagai penambahan fitur:
  palet biru-putih, header biru, card ringan, ikon jelas, dan hierarki menu yang
  mudah dipindai.
- Logo sumber di-crop tengah menjadi aset 1:1 beresolusi 1024 px tanpa mengubah
  proporsi simbol. Aset dipakai pada native splash, splash Flutter, login, dan
  header dashboard.
- Launcher icon dibuat untuk `mdpi`, `hdpi`, `xhdpi`, `xxhdpi`, dan `xxxhdpi`,
  ditambah adaptive icon Android 8+ dan round icon.
- Tidak ada package icon/splash baru; seluruh resource dibuat lokal agar build
  tetap ringan dan deterministik.
- `flutter analyze` kembali lulus tanpa issue, 4 test Flutter lulus, dan APK debug
  dengan branding baru berhasil dibangun.
- Instalasi APK pada emulator berhasil. Pemeriksaan layar penuh tertahan oleh ANR
  `com.android.systemui` pada AVD Pixel 8; ini masalah System UI emulator, bukan
  exception aplikasi TokoFlow. Tidak dilakukan reset/wipe AVD secara otomatis.

APK branding terbaru:

```text
D:\Project\pos\mobile\build\app\outputs\flutter-apk\app-debug.apk
Ukuran: 180.984.658 byte
```
