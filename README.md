# Contoh ERP Percetakan

Aplikasi operasional untuk usaha perlengkapan pernikahan: undangan, hantaran, dan pokok telur.

> Repo portofolio. Nama usaha "Contoh" dan logonya fiktif. Pelanggan, kontak, vendor, dan transaksi di dalamnya fiktif.

![Dashboard](docs/images/dashboard.png)

## Fitur

- Papan kanban order dengan tahap berbeda untuk tiap jenis produk
- Harga bertingkat, add-on, biaya express, dan snapshot harga per order
- Invoice tunggal atau gabungan, DP, dan pelunasan
- Penyewaan barang dengan pemeriksaan stok per tanggal
- Kalender, janji temu, pengingat tenggat, dan laporan keuangan bulanan
- Jejak aktivitas pengguna

## Teknologi

PHP 8.4, Laravel 13, Blade, JavaScript, SQLite atau MySQL/MariaDB, PHPUnit.

## Menjalankan

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed --seeder=DemoSeeder
php artisan serve
```

Masuk dengan `admin@example.com` dan kata sandi `demo-portofolio`.

## Pengujian

```sh
php vendor/bin/phpunit
```
