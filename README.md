# KostKita

Website pencarian dan penyewaan kost mahasiswa berbasis HTML, CSS, JavaScript, PHP, dan MySQL.

## Persyaratan

- Laragon
- Apache
- MySQL
- PHP 8 atau lebih baru
- Browser modern

## Instalasi dari hasil clone

Clone repository ke folder `www` Laragon:

```bash
git clone URL_REPOSITORY C:\laragon\www\KostKita
```

Jika folder project diletakkan di lokasi lain, ubah **Document Root** Laragon melalui:

```text
Menu → Preferences → General → Document Root
```

## Menyalakan Laragon

1. Buka aplikasi Laragon.
2. Klik **Start All**.
3. Pastikan Apache dan MySQL berstatus aktif.

## Membuat database MySQL

Buka HeidiSQL atau phpMyAdmin dari Laragon, kemudian jalankan SQL berikut:

```sql
CREATE DATABASE kostkita
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

Alternatifnya, import file:

```text
database.sql
```

Tabel `users`, `kosts`, `bookings`, dan `payments` akan dibuat otomatis oleh `api.php` saat API pertama kali dipanggil.

## Mengaktifkan driver MySQL PHP

Buka:

```text
Laragon → Menu → PHP → php.ini
```

Pastikan baris berikut aktif:

```ini
extension=pdo_mysql
```

Jika masih diawali tanda `;`, hapus tanda tersebut. Setelah itu klik **Restart All** di Laragon.

## Konfigurasi database

Tanpa konfigurasi tambahan, `api.php` memakai default Laragon (`127.0.0.1`, database `kostkita`, user `root`, tanpa password).

Untuk mengubahnya, salin `config.example.php` menjadi:

- `config.local.php` — dipakai saat situs dibuka dari `localhost`;
- `config.production.php` — dipakai saat situs dibuka dari domain hosting.

Kedua file tersebut masuk `.gitignore`, jadi password database tidak ikut ter-commit.

## Membuka website

Buka melalui browser:

```text
http://localhost/KostKita
```

atau:

```text
http://localhost/KostKita/login.html
```

Jangan membuka project dengan double-click atau alamat `file://`, karena API PHP dan koneksi database tidak akan berjalan.

## Alur pengujian

1. Buka halaman login.
2. Buat akun sebagai mahasiswa atau mitra pemilik.
3. Login menggunakan role yang sesuai.
4. Sebagai mahasiswa, ajukan sewa dan lakukan pembayaran.
5. Buka halaman riwayat sewa.
6. Periksa tabel `users`, `bookings`, dan `payments` di database MySQL.

## Endpoint API utama

```text
api.php?action=register
api.php?action=login
api.php?action=logout
api.php?action=me
api.php?action=kosts
api.php?action=booking
api.php?action=payment
api.php?action=orders
```

## Troubleshooting

### `Unknown database 'kostkita'`

Buat database dengan nama `kostkita` melalui HeidiSQL/phpMyAdmin.

### `could not find driver`

Aktifkan `extension=pdo_mysql` di `php.ini`, lalu restart Laragon.

### `404 Not Found`

Pastikan folder project berada di `C:\laragon\www\KostKita` dan Apache Laragon sedang aktif.

### Perubahan kode tidak terlihat

Pastikan browser mengakses folder project yang sama dengan folder yang diedit, lalu lakukan hard refresh:

```text
Ctrl + F5
```

## Struktur penting

```text
KostKita/
├── api.php
├── database.sql
├── index.html
├── login.html
├── admin.html
├── pembayaran.html
├── pengajuan-sewa.html
├── riwayat-sewa.html
├── css/
└── js/
```
