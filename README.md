# TokoFlow

TokoFlow adalah aplikasi POS Android untuk UMKM dengan backend REST API. MVP
Tahap 1-9 mencakup autentikasi, pegawai dan permission, master produk, inventory
berriwayat per cabang, kasir, diskon/bonus, retur/refund, pengeluaran, dashboard,
laporan manajemen, audit log, serta hardening UI/UX mobile yang responsif.

Identitas visual memakai logo TokoFlow biru pada launcher Android, native splash,
splash Flutter, login, dan header aplikasi. UI mengikuti pola biru-putih dengan
card sederhana, ikon yang mudah dikenali, dan menu berbasis permission.

## Tech Stack

- Flutter / Dart untuk aplikasi Android.
- Laravel dan Sanctum untuk REST API.
- MySQL untuk database.

## Requirements

- PHP dan Composer sesuai requirement `backend/composer.json`.
- MySQL service aktif.
- Flutter stable, Android Studio/SDK, Android command-line tools, dan lisensi SDK.
- JDK yang kompatibel dengan Gradle proyek.

## Setup MySQL

Database yang digunakan bernama `tokoflow`. Jika belum ada, jalankan hanya:

```sql
CREATE DATABASE tokoflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Jangan menaruh password asli di source code. Salin `backend/.env.example` menjadi
`backend/.env`, lalu isi `DB_USERNAME` dan `DB_PASSWORD` hanya pada `.env` lokal.

## Setup Backend

```powershell
cd D:\Project\pos\backend
composer install
php artisan key:generate
php artisan migrate
php artisan serve
```

Health check tersedia pada `http://127.0.0.1:8000/api/health`. Untuk production,
gunakan `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, dan konfigurasi server
production; jangan menjalankan development server sebagai deployment.

## Setup dan Run Flutter

```powershell
cd D:\Project\pos\mobile
flutter pub get
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
```

`10.0.2.2` hanya untuk Android Emulator yang mengakses Laravel di Windows host.
Untuk device atau production, ganti `API_BASE_URL` dengan URL API yang dapat
dijangkau dan menggunakan HTTPS. URL tidak di-hardcode di banyak screen.

Untuk demo di Android Emulator, jalankan backend dan Flutter di terminal berbeda:

```powershell
cd D:\Project\pos\backend
php artisan serve --host=0.0.0.0 --port=8000

cd D:\Project\pos\mobile
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
```

Satu akun owner lokal disiapkan untuk demo. Credential diberikan langsung kepada
pengelola proyek dan sengaja tidak ditulis di dokumentasi atau source code.

## Run Tests

```powershell
cd D:\Project\pos\backend
php artisan test
php vendor/bin/pint --test

cd D:\Project\pos\mobile
flutter analyze
flutter test
```

Test backend memakai database test terisolasi dan tidak mereset database MySQL
utama.

## Build APK

```powershell
cd D:\Project\pos\mobile
flutter build apk --debug --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
flutter build apk --release --dart-define=API_BASE_URL=https://api.example.com/api
```

Build release tidak menyimpan konfigurasi signing atau password ke Git. Siapkan
keystore privat di luar repository sebelum distribusi production. Cleartext HTTP
hanya diizinkan oleh manifest debug.

Dokumentasi tahapan, rumus laporan, hasil verifikasi, dan known limitations ada
di [docs/progress.md](docs/progress.md).
