# Integrasi Database KostKita

Backend menggunakan PHP 8+ dan MySQL Laragon dengan database bernama `kostkita`.

## Menjalankan project

1. Buat database `kostkita` melalui phpMyAdmin atau HeidiSQL Laragon.
2. Buka `php.ini` yang dipakai PHP (`php --ini`).
3. Aktifkan baris berikut dengan menghapus tanda `;` di depannya:

   ```ini
   extension=pdo_mysql
   ```

4. Jalankan dari folder project:

   ```bash
   php -S localhost:8000
   ```

5. Buka `http://localhost/KostKita/login.html`.

Fitur yang sudah terhubung ke database:

- registrasi dan login pengguna dengan password yang di-hash;
- data kost awal dan endpoint daftar kost;
- penyimpanan pengajuan/pesanan sewa;
- penyimpanan pembayaran dan kode transaksi;
- halaman riwayat sewa membaca data dari database.

Endpoint utama tersedia di `api.php?action=register`, `login`, `kosts`, `booking`, `payment`, dan `orders`.
