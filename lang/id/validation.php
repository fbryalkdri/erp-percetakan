<?php

return [
    'required' => ':attribute wajib diisi.',
    'required_if' => ':attribute wajib diisi.',
    'required_unless' => ':attribute wajib diisi.',
    'required_with' => ':attribute wajib diisi.',
    'integer' => ':attribute harus berupa bilangan bulat.',
    'numeric' => ':attribute harus berupa angka.',
    'decimal' => ':attribute maksimal dua angka desimal.',
    'string' => ':attribute harus berupa teks.',
    'array' => ':attribute harus berupa daftar.',
    'boolean' => ':attribute tidak valid.',
    'date_format' => ':attribute harus berupa tanggal atau jam yang sah.',
    'exists' => ':attribute tidak ditemukan.',
    'in' => ':attribute tidak valid.',
    'uuid' => 'Identitas permintaan tidak valid. Muat ulang halaman dan coba kembali.',
    'distinct' => ':attribute tidak boleh dipilih lebih dari sekali.',
    'min' => ['numeric' => ':attribute minimal :min.', 'string' => ':attribute minimal :min karakter.', 'array' => ':attribute minimal :min item.'],
    'max' => ['numeric' => ':attribute maksimal :max.', 'string' => ':attribute maksimal :max karakter.', 'array' => ':attribute maksimal :max item.'],
    'between' => ['numeric' => ':attribute harus antara :min dan :max.'],
    'attributes' => ['title' => 'Judul', 'appointment_date' => 'Tanggal janji', 'appointment_time' => 'Jam', 'name' => 'Nama', 'type' => 'Jenis', 'category' => 'Kategori', 'amount' => 'Nominal', 'description' => 'Uraian', 'expense_date' => 'Tanggal pengeluaran', 'event_date' => 'Tanggal acara', 'payment_date' => 'Tanggal pembayaran', 'quantity' => 'Kuantitas', 'customer_name' => 'Nama pelanggan', 'rental_item_id' => 'Wadah', 'total_quantity' => 'Jumlah inventaris', 'unit_price' => 'Harga satuan', 'unit_cost' => 'Biaya satuan'],
];
