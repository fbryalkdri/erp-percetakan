# Kontrak desain Contoh ERP

Pilihan pengguna terbaru: hijau Contoh #346739 dengan pola navigasi mirip Odoo. Dasar tata letak: Framed sheet, seed 305420868; tipografi dan susunan ruang kerja dipertahankan. Aksi Batal, Tidak, dan Hapus menggunakan merah, terpisah dari warna utama.

## Pekerjaan utama

Staf mencari pesanan dan memutuskan pekerjaan berikutnya. Dashboard menampilkan ringkasan nyata dan kanban lima produk; tombol Order baru selalu dapat ditemukan. Identitas khas Contoh muncul pada nama produk, tahapan wedding supplier, tenggat H-7/H+4, dan ringkasan DP.

## Tata letak

Sidebar berlabel 228 px, area kerja putih, aksen dan header hijau #346739 dengan hover #29522d, serta latar hijau abu lembut. Logo krem asli dari `public/assets/logo.png` tampil di atas latar hijau pada navigasi, halaman masuk, dan invoice. Favicon dan monogram sidebar menggunakan `public/assets/contoh-favicon.png`. Tipografi Segoe UI/system sans lokal dengan angka tabular dan jarak baris 1,5. Ukuran teks utama 16 px, label 14 px. Judul 26 px pada desktop dan 22 px pada ponsel. Panel 8 px, kontrol 6 px. Hindari gradient, gambar dekoratif, angka palsu dan ikon KPI berulang.

Polish visual mempertahankan Framed sheet: penekanan warna pada jumlah order utama, sidebar dengan kelompok yang jelas, kolom kanban sejajar, kartu dengan border saat hover, serta keadaan fokus form yang terlihat. Aksen cetak A4 mengikuti warna hijau; latar logo meminta pencetakan warna agar logo krem tetap terbaca. Status bahaya tetap merah dan peringatan tetap amber.

Pada lebar kecil sidebar menjadi drawer dengan tombol menu, form menjadi satu kolom, tabel/kanban menggulir di dalam area sendiri. Semua layar mempunyai judul, tindakan utama, keadaan kosong, pesan validasi, focus keyboard dan konfirmasi hapus yang menjelaskan akibatnya.

Indikator tenggat menggunakan label dan warna: normal, peringatan maksimal 7 hari, bahaya maksimal 3 hari, terlambat bila tanggal sudah lewat. Ambang ini adalah default implementasi di `config/contoh.php`, bukan janji SLA express baru. Tanpa tanggal mulai/akhir peminjaman, seluruh booking yang belum kembali menahan kapasitas inventaris secara konservatif.

## Pertanyaan setiap layar

- Dashboard: pesanan apa yang perlu dikerjakan sekarang?
- Order: pesanan mana yang dicari dan bagaimana progresnya?
- Detail: apa rincian, pembayaran dan langkah berikutnya?
- Invoice: berapa tagihan, DP dan saldo pelanggan?
- Keuangan: transaksi apa yang membentuk angka bulan ini?
- Rental: wadah mana yang masih dipinjam dan berapa yang tersedia?
- Kalender: acara atau tenggat apa yang mendekat?
- Janji temu: siapa dijadwalkan hari ini/besok dan apa yang perlu dilaporkan?
- Master: produk, rentang harga dan add-on apa yang aktif?
