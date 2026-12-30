<?php

namespace Tests\Feature;

use App\Models\Order;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_account_can_sign_in_and_data_is_never_loaded_twice(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(11, Order::count());
        $this->post('/login', ['email' => 'admin@example.com', 'password' => DemoSeeder::PASSWORD]);
        $this->assertAuthenticated();

        $this->expectException(RuntimeException::class);
        $this->seed(DemoSeeder::class);
    }
}
