<?php

namespace App\Support;

/** The step-by-step guide shown on the dashboard, one list per order type. Every stage in config('contoh.types') belongs to one step. */
class WorkflowGuide
{
    /** @return list<array{title: string, text: string, stages: list<string>, link?: array{string, string}}> */
    public static function steps(string $type): array
    {
        $create = ['title' => 'Catat order', 'text' => 'Tekan Order baru, lalu isi data pelanggan, produk, dan tanggal acara.', 'stages' => ['Order Masuk'], 'link' => ['orders.create', 'Buat order baru']];
        $deposit = fn (string $stage): array => ['title' => 'Terima DP', 'text' => 'Catat DP saat membuat order, atau nanti di detail order bagian Catat pembayaran. Setelah itu pindahkan tahapnya.', 'stages' => [$stage]];
        $settle = fn (array $stages, string $text = 'Catat pelunasan di detail order sampai sisa tagihan Rp0, lalu pindahkan ke Selesai.'): array => ['title' => 'Pelunasan dan selesai', 'text' => $text, 'stages' => $stages];

        return match ($type) {
            'undangan_produksi' => [
                $create,
                ['title' => 'Kerjakan desain', 'text' => 'Pindahkan order ke Design dan isi nama desainernya di detail order.', 'stages' => ['Design']],
                ['title' => 'Minta persetujuan', 'text' => 'Pindahkan ke ACC dan pilih durasinya. Unggah file desain, lalu kirim tautan dan PIN ke pelanggan.', 'stages' => ['ACC']],
                ['title' => 'Cek lalu cetak', 'text' => 'Setelah pelanggan setuju, order pindah sendiri ke QC. Kalau minta revisi, order kembali ke Design.', 'stages' => ['QC', 'Produksi dan Finishing', 'QC Kedua']],
                $settle(['Pelunasan dan Pengiriman', 'Selesai'], 'Catat pelunasan di detail order, kirim barangnya, lalu pindahkan ke Selesai.'),
            ],
            'undangan_reseller' => [
                $create,
                $deposit('DP Diterima'),
                ['title' => 'Pesan ke Mitra', 'text' => 'Teruskan pesanan ke Mitra, lalu mintakan persetujuan desainnya ke pelanggan.', 'stages' => ['Order ke Mitra', 'Design Mitra', 'ACC Design']],
                ['title' => 'Pantau produksi', 'text' => 'Isi estimasi selesai dan tiba lewat Ubah estimasi. Lunasi Mitra sebelum barang dikirim.', 'stages' => ['Produksi Mitra', 'Lunasi Mitra', 'Kirim Kota Contoh', 'Tiba']],
                $settle(['Pelunasan', 'Selesai']),
            ],
            'undangan_digital' => [
                $create,
                $deposit('DP Diterima'),
                ['title' => 'Kumpulkan data', 'text' => 'Minta nama, acara, lokasi, dan foto dari pelanggan sebelum desain dimulai.', 'stages' => ['Pengumpulan Data']],
                ['title' => 'Desain dan publikasi', 'text' => 'Kerjakan desain, minta persetujuan pelanggan, lalu publikasikan undangannya.', 'stages' => ['Design', 'ACC Design', 'Publikasi']],
                $settle(['Pelunasan', 'Selesai']),
            ],
            'hantaran' => [
                $create,
                $deposit('DP / Booking'),
                ['title' => 'Terima barang dan kerjakan', 'text' => 'Barang dari pelanggan masuk 7 hari sebelum acara, lalu hantaran dikerjakan.', 'stages' => ['Barang Masuk H-7', 'Pengerjaan']],
                $settle(['Pelunasan', 'Selesai']),
                ['title' => 'Terima kembali box', 'text' => 'Box kembali 4 hari setelah acara. Tandai pengembaliannya di Sewa Tempat.', 'stages' => ['Box Dikembalikan H+4'], 'link' => ['rentals.index', 'Buka Sewa Tempat']],
            ],
            'pokok_telur' => [
                $create,
                $deposit('DP'),
                ['title' => 'Produksi', 'text' => 'Mulai kerjakan 7 hari sebelum acara.', 'stages' => ['Produksi H-7']],
                $settle(['Pelunasan', 'Diambil', 'Selesai'], 'Catat pelunasan di detail order. Setelah barang diambil pelanggan, pindahkan ke Selesai.'),
            ],
            default => [
                $create,
                $deposit('DP Diterima'),
                ['title' => 'Kerjakan pesanan', 'text' => 'Pindahkan ke Pengerjaan dan pantau tanggal acaranya di Kalender.', 'stages' => ['Pengerjaan'], 'link' => ['calendar', 'Buka Kalender']],
                $settle(['Pelunasan', 'Selesai']),
            ],
        };
    }
}
