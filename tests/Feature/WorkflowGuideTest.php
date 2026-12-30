<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\WorkflowGuide;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class WorkflowGuideTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_dashboard_guide_covers_every_stage_of_every_order_type_in_order(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (config('contoh.types') as $type => $settings) {
            $steps = WorkflowGuide::steps($type);
            $this->assertSame($settings['stages'], array_merge(...array_column($steps, 'stages')), $type);
            $this->get(route('dashboard', ['type' => $type]))->assertOk()
                ->assertSee('Alur '.$settings['label'])->assertSee('Cara pakai')->assertSeeInOrder(array_column($steps, 'title'));
        }
    }

    public function test_work_pages_carry_their_own_short_guide(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('orders.index'))->assertOk()->assertSee('Cara pakai')->assertSee('Tekan Order baru');
        $this->get(route('finance.index'))->assertOk()->assertSee('Catat pengeluaran, lalu lampirkan');
        $this->get(route('rentals.index'))->assertOk()->assertSee('tekan Kembali di tab Belum kembali');
    }
}
