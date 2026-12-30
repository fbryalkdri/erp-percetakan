<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_production_board_tracks_stage_age_design_activity_and_location(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(10, 0));
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create([
            'type' => 'undangan_produksi', 'current_stage' => 'Design',
            'stage_updated_at' => now()->subHours(25), 'event_date' => null,
        ]);
        $order->payments()->create(['request_token' => (string) Str::uuid(), 'type' => 'DP', 'amount' => 500000, 'payment_date' => today()]);

        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder([
            '>Order Masuk<', '>Design<', '>ACC<', '>QC<', '>Produksi dan Finishing<', '>QC Kedua<', '>Pelunasan dan Pengiriman<',
        ], false)->assertSee('1 hari 1 jam di tahap ini')->assertSee('DP tercatat')->assertSee('Design belum diperbarui selama 24 jam');
        $this->getJson(route('notifications.index'))->assertJsonFragment(['title' => 'Design belum diperbarui']);
        $this->patch(route('orders.stage', $order), ['stage' => 'DP Diterima', 'version' => 1])->assertSessionHasErrors('stage');

        $this->patch(route('orders.production', $order), [
            'version' => 1, 'design_owner' => 'Nadia', 'production_vendor' => 'Vendor Sablon', 'design_progress' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Nadia', $order->fresh()->design_owner);
        $this->assertSame('Vendor Sablon', $order->fresh()->production_vendor);
        $this->assertSame('1 hari 1 jam', $order->fresh()->stage_duration);
        $this->getJson(route('notifications.index'))->assertJsonMissing(['title' => 'Design belum diperbarui']);
        $this->patch(route('orders.stage', $order), ['stage' => 'Produksi dan Finishing', 'version' => 2])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertOk()->assertSee('Vendor Sablon');
    }

    public function test_only_actual_vendor_costs_count_for_order_and_monthly_hpp(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->assertSame(500000, $order->hpp);
        $this->assertFalse($order->hpp_is_pending);

        $this->put(route('orders.costs', $order), ['version' => 1, 'cost_lines' => [
            ['description' => 'Kertas', 'vendor' => 'Asia Mandiri', 'estimate' => 250000, 'actual' => 240000],
            ['description' => 'Sablon', 'vendor' => 'Vendor Sablon', 'estimate' => 100000, 'actual' => null],
            ['description' => 'Finishing', 'vendor' => 'Contoh', 'estimate' => 40000, 'actual' => 35000],
        ]])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(275000, $order->hpp);
        $this->assertTrue($order->hpp_is_pending);
        $this->assertSame(1000000, $order->grand_total);
        $order->payments()->create([
            'request_token' => (string) Str::uuid(), 'type' => 'DP',
            'amount' => 500000, 'payment_date' => '2026-12-15',
        ]);
        $this->get(route('finance.index', ['month' => '2026-12', 'tab' => 'hpp']))
            ->assertOk()->assertViewHas('hpp', 137500)
            ->assertViewHas('hppRows', fn ($rows): bool => $rows->sole()['order']->hpp_is_pending);
        $this->get(route('orders.show', $order))->assertOk()
            ->assertSeeInOrder(['Total HPP tersimpan', 'Rp275.000', 'Estimasi laba order', 'Rp725.000']);
        $this->put(route('orders.costs', $order), ['version' => 1, 'cost_lines' => $order->cost_lines])
            ->assertSessionHasErrors('version');

        $lines = $order->cost_lines;
        $lines[1]['actual'] = 0;
        $this->put(route('orders.costs', $order), ['version' => $order->version, 'cost_lines' => $lines])
            ->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertFalse($order->hpp_is_pending);
        $this->assertSame(275000, $order->hpp);
    }

    public function test_customer_approves_current_signed_design_only_after_all_checks(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(10, 0));
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['type' => 'undangan_produksi', 'current_stage' => 'ACC']);
        $this->uploadDesign($order);
        $order->refresh();
        $oldLink = $order->designReviewUrl();
        $oldPath = $order->design_review['path'];
        $this->uploadDesign($order);
        $order->refresh();
        $link = $order->designReviewUrl();
        $path = $order->design_review['path'];

        $this->patch(route('orders.stage', $order), ['stage' => 'QC', 'version' => 3])->assertSessionHasErrors('stage');
        Auth::logout();
        $this->get($oldLink)->assertNotFound();
        Storage::disk('local')->assertMissing($oldPath);
        $this->get($link.'&extra=invalid')->assertForbidden();
        $this->get($link)->assertOk()->assertSee('Cek sebelum menyetujui');
        $this->get($order->designReviewUrl('design.preview'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('orders.design.approved', $order))->assertRedirect(route('login'));
        $this->from($link)->post($link, ['decision' => 'approve'])->assertSessionHasErrors('checklist.couple');

        $this->post($link, [
            'decision' => 'approve', 'address' => 'Jalan Merdeka',
            'checklist' => array_fill_keys(array_keys(config('contoh.design_checklist')), '1'),
        ])->assertRedirect($link);
        $order->refresh();
        $this->assertSame('QC', $order->current_stage);
        $this->assertSame($path, $order->approved_design_path);
        $this->assertSame('Jalan Merdeka', $order->design_review['address']);
        $this->get($link)->assertOk()->assertSee('Desain final sudah disetujui.');
        $this->post($link, ['decision' => 'revise', 'revision_notes' => 'Perubahan'])->assertConflict();
        $this->actingAs(User::factory()->create())->get(route('orders.design.approved', $order))->assertOk()->assertDownload($order->number.'-desain-acc.pdf');
        $this->travel(3)->days();
        $this->get($link)->assertForbidden();
    }

    public function test_invalid_customer_revision_returns_to_signed_review_after_preview_request(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['type' => 'undangan_produksi', 'current_stage' => 'ACC']);
        $this->uploadDesign($order);
        Auth::logout();
        $order->refresh();
        $link = $order->designReviewUrl();

        $cookieName = config('session.cookie');
        $review = $this->get($link)->assertOk();
        $this->withCookie($cookieName, $review->getCookie($cookieName)->getValue());
        $this->get($order->designReviewUrl('design.preview'))->assertOk();
        $this->assertSame($order->designReviewUrl('design.preview'), session()->previousUrl());

        $this->post($link, ['decision' => 'revise', 'address' => 'Jalan Merdeka'])
            ->assertRedirect($link)
            ->assertSessionHasErrors('revision_notes')
            ->assertSessionHasInput('address', 'Jalan Merdeka');

        $this->get($link)->assertOk()->assertSee('Catatan revisi wajib diisi.');
        $this->assertSame('ACC', $order->fresh()->current_stage);
    }

    public function test_customer_revision_returns_order_to_design_and_restarts_activity_clock(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['type' => 'undangan_produksi', 'current_stage' => 'ACC']);
        $this->uploadDesign($order);
        Auth::logout();
        $link = $order->fresh()->designReviewUrl();
        $this->post($link, ['decision' => 'revise', 'revision_notes' => 'Perbaiki nama'])->assertRedirect($link);
        $order->refresh();
        $this->assertSame('Design', $order->current_stage);
        $this->assertFalse($order->design_stale);
        $this->assertNull($order->approved_design_path);
        $this->assertSame('Perbaiki nama', $order->design_review['revision_notes']);
    }

    private function uploadDesign(Order $order): void
    {
        $this->post(route('orders.design.store', $order), [
            'version' => $order->fresh()->version, 'deadline' => today()->addDays(2)->toDateString(),
            'design' => UploadedFile::fake()->createWithContent('final.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();
    }
}
