<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class InvoiceOptionsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_invoice_can_select_another_bank_or_explicitly_clear_default_bank(): void
    {
        config(['contoh.banks' => ['utama' => ['name' => 'Bank contoh A', 'account' => '111122223333', 'holder' => 'Contoh'], 'kedua' => ['name' => 'Bank contoh B', 'account' => '444455556666', 'holder' => 'Contoh']]]);
        $order = Order::factory()->create(['bank_key' => 'utama']);

        $this->get('/orders/'.$order->id.'/invoice?bank=kedua')->assertOk()->assertViewHas('bankKey', 'kedua')->assertViewHas('bank', config('contoh.banks.kedua'));
        $this->get('/orders/'.$order->id.'/invoice?bank=')->assertOk()->assertViewHas('bankKey', null)->assertViewHas('bank', null);
    }
}
