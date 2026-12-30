<?php

return [
    'business' => [
        'name' => env('CONTOH_BUSINESS_NAME', 'Contoh Percetakan'),
        'address' => env('CONTOH_ADDRESS', 'Jl. Contoh No. 1, Kota Contoh'),
        'phone' => env('CONTOH_PHONE', '+62 800-0000-0000'),
    ],
    'invoice' => [
        'tagline' => env('CONTOH_INVOICE_TAGLINE', 'Percetakan Undangan'),
        'payment_instructions' => env('CONTOH_INVOICE_PAYMENT_INSTRUCTIONS', 'Pelunasan maksimal sebelum pesanan diambil.'),
        'transfer_instructions' => env('CONTOH_INVOICE_TRANSFER_INSTRUCTIONS', 'Harap mengirimkan bukti transfer ke admin.'),
    ],
    'banks' => array_filter([
        'utama' => env('CONTOH_BANK_NAME') && env('CONTOH_BANK_ACCOUNT') ? [
            'name' => env('CONTOH_BANK_NAME'), 'account' => env('CONTOH_BANK_ACCOUNT'), 'holder' => env('CONTOH_BANK_HOLDER', 'Contoh Percetakan'),
        ] : null,
        'kedua' => env('CONTOH_BANK_2_NAME') && env('CONTOH_BANK_2_ACCOUNT') ? [
            'name' => env('CONTOH_BANK_2_NAME'), 'account' => env('CONTOH_BANK_2_ACCOUNT'), 'holder' => env('CONTOH_BANK_2_HOLDER', 'Contoh Percetakan'),
        ] : null,
    ]),
    'types' => [
        'undangan_produksi' => ['label' => 'Undangan Produksi', 'prefix' => 'UPR', 'stages' => ['Order Masuk', 'Design', 'ACC', 'QC', 'Produksi dan Finishing', 'QC Kedua', 'Pelunasan dan Pengiriman', 'Selesai']],
        'undangan_reseller' => ['label' => 'Undangan Reseller', 'prefix' => 'URS', 'stages' => ['Order Masuk', 'DP Diterima', 'Order ke Mitra', 'Design Mitra', 'ACC Design', 'Produksi Mitra', 'Lunasi Mitra', 'Kirim Kota Contoh', 'Tiba', 'Pelunasan', 'Selesai']],
        'undangan_digital' => ['label' => 'Undangan Digital', 'prefix' => 'UDG', 'stages' => ['Order Masuk', 'DP Diterima', 'Pengumpulan Data', 'Design', 'ACC Design', 'Publikasi', 'Pelunasan', 'Selesai']],
        'hantaran' => ['label' => 'Hantaran', 'prefix' => 'HTR', 'stages' => ['Order Masuk', 'DP / Booking', 'Barang Masuk H-7', 'Pengerjaan', 'Pelunasan', 'Selesai', 'Box Dikembalikan H+4']],
        'pokok_telur' => ['label' => 'Pokok Telur', 'prefix' => 'PKT', 'stages' => ['Order Masuk', 'DP', 'Produksi H-7', 'Pelunasan', 'Diambil', 'Selesai']],
        'lainnya' => ['label' => 'Lainnya', 'prefix' => 'LNY', 'stages' => ['Order Masuk', 'DP Diterima', 'Pengerjaan', 'Pelunasan', 'Selesai']],
    ],
    'production_vendors' => ['Vendor Sablon', 'Vendor Cetak', 'Vendor Finishing', 'Contoh', 'Vendor Akrilik'],
    'design_checklist' => [
        'couple' => 'Nama dan gelar kedua mempelai sudah benar',
        'parents' => 'Nama orang tua sudah benar',
        'event' => 'Hari, tanggal, jam, dan lokasi acara sudah benar',
        'maps' => 'QR atau link Maps sudah dicoba dan mengarah ke lokasi',
        'order' => 'Tipe dan jumlah pesanan sudah sesuai',
    ],
    'completed_stages' => ['Selesai', 'Box Dikembalikan H+4'],
    'deadlines' => ['warning_days' => 7, 'danger_days' => 3],
    'express' => [
        ['name' => 'Elite Order', 'percent' => 50, 'days' => 20],
        ['name' => 'Premium Order', 'percent' => 40, 'days' => 28],
        ['name' => 'Priority I', 'percent' => 35, 'days' => 15],
        ['name' => 'Priority II', 'percent' => 25, 'days' => 20],
        ['name' => 'Priority III', 'percent' => 15, 'days' => 25],
    ],
    'expense_categories' => ['Bahan Baku', 'Supplier / Mitra', 'Operasional', 'Transport', 'Cetak / Print', 'Lainnya'],
];
