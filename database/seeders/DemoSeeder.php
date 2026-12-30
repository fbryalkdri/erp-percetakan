<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\OrderService;
use App\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DemoSeeder extends Seeder
{
    /** Public on purpose: this account only ever opens fictional data. */
    public const PASSWORD = 'demo-portofolio';

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (Product::exists() || Order::exists() || RentalItem::exists() || Addon::exists() || Appointment::exists() || Expense::exists() || User::exists()) {
            throw new RuntimeException('Data demo hanya dapat dimuat pada database Contoh yang masih kosong.');
        }
        DB::transaction(function (): void {
            (new User)->forceFill(['name' => 'Admin Demo', 'email' => 'admin@example.com', 'role' => UserRole::Admin, 'password' => self::PASSWORD])->save();
            $catalog = [];
            foreach ([
                ['undangan_produksi', 'Softcover Linen', 7500, 4000],
                ['undangan_produksi', 'Hardcover Floral', 14000, 8000],
                ['undangan_reseller', 'Mitra Elegant', 12000, 7000],
                ['hantaran', 'Hantaran Kaca Gold', 175000, 80000],
                ['hantaran', 'Hantaran Rustic', 150000, 70000],
                ['pokok_telur', 'Pokok Telur Akrilik', 35000, 18000],
            ] as [$type, $name, $price, $cost]) {
                $product = Product::create(['type' => $type, 'name' => $name, 'active' => true]);
                $product->tiers()->create(['min_quantity' => 1, 'max_quantity' => 299, 'unit_price' => $price, 'unit_cost' => $cost]);
                $product->tiers()->create(['min_quantity' => 300, 'max_quantity' => null, 'unit_price' => max(1, $price - 500), 'unit_cost' => $cost]);
                $catalog[$name] = $product;
            }
            $ribbon = Addon::create(['name' => 'Pita satin', 'unit_price' => 1000, 'unit_cost' => 400, 'active' => true]);
            Addon::create(['name' => 'Wax seal', 'unit_price' => 1500, 'unit_cost' => 600, 'active' => true]);
            Addon::create(['name' => 'Amplop premium', 'unit_price' => 2000, 'unit_cost' => 1000, 'active' => true]);
            $box = RentalItem::create(['name' => 'Box kaca gold', 'category' => 'hantaran', 'total_quantity' => 24, 'unit_price' => 50000, 'active' => true]);
            RentalItem::create(['name' => 'Dulang akrilik', 'category' => 'pokok_telur', 'total_quantity' => 16, 'unit_price' => 75000, 'active' => true]);
            $service = app(OrderService::class);
            foreach ([
                ['Nadia & Farhan', 'Softcover Linen', 300, 18, 'Design'],
                ['Alya & Rizky', 'Hardcover Floral', 200, 24, 'ACC'],
                ['Tiara & Fikri', 'Softcover Linen', 400, 10, 'Produksi dan Finishing'],
                ['Citra & Daffa', 'Hardcover Floral', 150, 6, 'QC Kedua'],
                ['Maya & Reza', 'Softcover Linen', 250, 32, 'Order Masuk'],
                ['Intan & Arif', 'Softcover Linen', 500, 15, 'Design'],
                ['Nadia & Farhan', 'Hantaran Kaca Gold', 6, 18, 'DP / Booking'],
                ['Salsa & Ilham', 'Hantaran Rustic', 5, 5, 'Pengerjaan'],
                ['Putri & Akbar', 'Mitra Elegant', 300, 30, 'Design Mitra'],
                ['Rani & Fauzan', 'Pokok Telur Akrilik', 100, 7, 'Produksi H-7'],
            ] as $index => [$customer, $name, $quantity, $days, $stage]) {
                $product = $catalog[$name]->load('tiers');
                $tier = $product->tierFor($quantity);
                $payload = ['request_token' => (string) Str::uuid(), 'customer_name' => $customer, 'phone' => null, 'type' => $product->type, 'product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => $tier->unit_price, 'unit_cost' => $tier->unit_cost, 'event_date' => today()->addDays($days)->toDateString(), 'notes' => 'Data demo untuk mencoba alur aplikasi.', 'dp_received' => $index !== 4, 'payment_date' => today()->toDateString()];
                if ($product->type === 'undangan_produksi' && $index % 2 === 0) {
                    $payload['addons'] = [['id' => $ribbon->id, 'quantity' => $quantity]];
                }
                if ($product->type === 'hantaran') {
                    $payload['rentals'] = [['id' => $box->id, 'quantity' => $quantity]];
                }
                $order = $service->save($payload);
                $order->update(['current_stage' => $stage, 'version' => 2, 'stage_updated_at' => now()->subHours($index + 1)]);
            }
            $service->save(['request_token' => (string) Str::uuid(), 'customer_name' => 'Dewi & Hafiz', 'type' => 'lainnya', 'product_name' => 'Hampers keluarga', 'quantity' => 20, 'unit_price' => 125000, 'unit_cost' => 75000, 'event_date' => today()->addDays(12)->toDateString()]);
            $box->bookings()->create(['customer_name' => 'Nisa & Bima', 'event_date' => today()->subDays(8)->toDateString(), 'quantity' => 2, 'unit_price' => 50000, 'notes' => 'Data demo · peminjaman manual']);
            foreach ([['Konsultasi desain undangan', 'Nadia & Farhan', 0, '10:00'], ['Pemilihan model hantaran', 'Salsa & Ilham', 0, '14:30'], ['ACC desain hardcover', 'Alya & Rizky', 1, '11:00'], ['Pengambilan pokok telur', 'Rani & Fauzan', 4, '09:00']] as [$title, $customer, $days, $time]) {
                Appointment::create(['title' => $title, 'customer_name' => $customer, 'appointment_date' => today()->addDays($days)->toDateString(), 'appointment_time' => $time, 'notes' => 'Data demo.']);
            }
            foreach ([['Operasional', 'Listrik studio', 450000], ['Transport', 'Pengiriman pesanan', 125000], ['Cetak / Print', 'Proof warna undangan', 180000]] as [$category, $description, $amount]) {
                Expense::create(['category' => $category, 'description' => $description, 'amount' => $amount, 'expense_date' => today()->toDateString()]);
            }
        });
        $this->command?->info('Akun demo: admin@example.com, kata sandi: '.self::PASSWORD);
    }
}
