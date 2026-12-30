<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_new_production_order_requires_a_designer_and_totals_recorded_material_usage(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['type' => 'undangan_produksi']);
        $payload = [
            'request_token' => (string) Str::uuid(),
            'type' => 'undangan_produksi',
            'customer_name' => 'Nadia dan Farhan',
            'product_id' => $product->id,
            'quantity' => 100,
            'unit_price' => 15000,
            'cost_lines' => [
                ['description' => 'Kertas', 'vendor' => 'Vendor A', 'usage_quantity' => '100', 'usage_unit' => 'lembar', 'actual_unit_cost' => 2500],
                ['description' => 'Tinta', 'vendor' => 'Vendor B', 'usage_quantity' => '0.125', 'usage_unit' => 'liter', 'actual_unit_cost' => 5100, 'actual' => 99999],
                ['description' => 'Tali', 'vendor' => 'Vendor C', 'usage_quantity' => '2', 'usage_unit' => 'meter', 'estimate' => 10000],
            ],
        ];

        $this->post(route('orders.store'), $payload)->assertSessionHasErrors('design_owner');
        $this->post(route('orders.store'), $payload + ['design_owner' => 'Desainer eksternal'])->assertSessionHasNoErrors();
        $order = Order::query()->sole();

        $this->assertSame('Desainer eksternal', $order->design_owner);
        $this->assertSame([], $order->acc_workflow);
        $this->assertSame(638, $order->cost_lines[1]['actual']);
        $this->assertSame(250638, $order->hpp);
        $this->assertTrue($order->hpp_is_pending);
        $this->putJson(route('orders.costs', $order), ['version' => 1, 'cost_lines' => [
            ['description' => 'Tinta', 'vendor' => 'Vendor B', 'actual_unit_cost' => 5100],
        ]])->assertUnprocessable()->assertJsonValidationErrors('cost_lines.0.usage_quantity');
    }

    public function test_acc_timing_pin_renewal_and_signed_approval_from_the_customer(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(9, 0));
        Storage::fake('local');
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $order = Order::factory()->create(['type' => 'undangan_produksi', 'current_stage' => 'Design', 'acc_workflow' => [], 'design_owner' => 'Dina']);
        $move = fn (string $stage, int $version, array $extra = []) => $this->patchJson(route('orders.stage', $order), compact('stage', 'version') + $extra);
        $move('ACC', 1)->assertUnprocessable()->assertJsonValidationErrors('acc_duration_hours');
        $move('QC', 1)->assertUnprocessable()->assertJsonValidationErrors('stage');
        $move('ACC', 1, ['acc_duration_hours' => 24])->assertOk()->assertJsonPath('acc_timing.color', 'green');
        $move('Produksi dan Finishing', 2)->assertUnprocessable()->assertJsonValidationErrors('stage');
        $this->post(route('orders.design.store', $order), [
            'version' => 2, 'design' => UploadedFile::fake()->createWithContent('final.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $order->refresh();
        $share = $this->getJson(route('orders.design.share', $order))->assertOk()->json();
        $link = $share['link'];
        $pin = $share['pin'];
        $preview = $order->designReviewUrl('design.preview');
        $unlock = $order->designReviewUrl('design.unlock');
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $pin);
        $this->assertStringContainsString($pin, $share['message']);
        $this->assertNotSame($pin, $order->acc_workflow['pin']);
        $this->travel(12)->hours();
        $this->assertSame('green', $order->acc_timing['color']);
        $this->travel(1)->second();
        $this->assertSame('yellow', $order->acc_timing['color']);
        $this->travel(6)->hours();
        $this->assertSame('red', $order->acc_timing['color']);
        $this->travel(6)->hours();
        $this->getJson($link)->assertForbidden();
        $this->withSession(['erp_last_activity_at' => now()->timestamp]);
        $this->patchJson(route('orders.design.renew', $order), ['version' => 3, 'acc_duration_hours' => 24])
            ->assertOk()->assertJsonPath('acc_timing.color', 'green')->assertJsonPath('acc_timing.elapsed_seconds', 0);
        $this->getJson(route('orders.design.share', $order))->assertOk()->assertJsonPath('link', $link)->assertJsonPath('pin', $pin);

        Auth::logout();
        $this->getJson(route('orders.design.share', $order))->assertUnauthorized();
        $this->getJson($link)->assertOk()->assertJsonPath('pin_required', true)->assertJsonPath('unlock_url', $unlock);
        $this->get($preview)->assertForbidden();
        $this->post($link, ['decision' => 'approve'])->assertForbidden();
        $this->post($unlock, ['pin' => '000000'])->assertRedirect($link)->assertSessionHasErrors('pin');
        $unlocked = $this->post($unlock, ['pin' => $pin])->assertRedirect($link);
        $cookie = config('session.cookie');
        $this->withCookie($cookie, $unlocked->getCookie($cookie)->getValue());
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($link)->assertOk()->assertSee('Buka desain final (PDF)')
            ->assertSee('data-pdf-preview', false)->assertSee('vendor/pdfjs/pdf.min.js', false)->assertSee('contoh-pdf.js', false)
            ->assertSee('Nama lengkap')->assertSee('data-signature-pad', false);

        $approval = [
            'decision' => 'approve', 'recipient' => 'Nadia Putri', 'address' => 'Jalan Merdeka 1',
            'design_version' => substr(hash('sha256', $order->design_review['path']), 0, 16),
            'address_confirmed' => '1',
            'checklist' => array_fill_keys(array_keys(config('contoh.design_checklist')), '1'),
        ];
        $this->post($link, $approval)->assertRedirect($link)->assertSessionHasErrors('signature_image');
        $signature = UploadedFile::fake()->createWithContent('signature.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j7p8AAAAASUVORK5CYII=',
        ));
        $this->post($link, $approval + ['signature_image' => $signature])->assertRedirect($link)->assertSessionHasNoErrors();
        $order->refresh();

        $this->assertSame('QC', $order->current_stage);
        $this->assertTrue($order->hasCurrentDesignApproval());
        $this->assertSame('Nadia Putri', $order->acc_workflow['approval']['name']);
        Storage::disk('local')->assertExists([$order->approved_design_path, $order->acc_workflow['approval']['signature_path']]);
        $signatureLink = $order->designReviewUrl('design.signature');
        $this->get($link)->assertOk()->assertSee('Bukti persetujuan')->assertSee('Nadia Putri')->assertSee('data-pdf-preview', false)->assertSee($signatureLink);
        $this->get($signatureLink)->assertOk()->assertHeader('Content-Type', 'image/png');
        session()->forget('acc_access.'.$order->design_review['token']);
        session()->save();
        $this->get($signatureLink)->assertForbidden();
        $this->get(route('orders.design.signature', $order))->assertRedirect(route('login'));
        $this->actingAs($admin)->get(route('orders.design.signature', $order))->assertDownload('tanda-tangan-acc.png');
        $move('Produksi dan Finishing', $order->version)->assertOk();
    }

    public function test_shared_acc_link_shows_order_changes_made_after_sharing(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['type' => 'undangan_produksi', 'current_stage' => 'ACC', 'quantity' => 50, 'version' => 1]);
        $this->post(route('orders.design.store', $order), [
            'version' => $order->version, 'deadline' => now()->addDays(2)->toDateString(),
            'design' => UploadedFile::fake()->createWithContent('final.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $order->refresh();
        $link = $order->designReviewUrl();
        $this->get($link)->assertOk()->assertSee('50 pcs');

        $this->put(route('orders.update', $order), [
            'version' => $order->version, 'customer_name' => $order->customer_name, 'event_date' => '2027-02-14',
            'type' => $order->type, 'product_source' => 'custom', 'product_name' => $order->product_name,
            'quantity' => 65, 'unit_price' => $order->unit_price, 'unit_cost' => $order->unit_cost,
        ])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(65, $order->design_review['quantity']);
        $this->assertSame($link, $order->designReviewUrl());

        Auth::logout();
        $this->get($link)->assertOk()->assertSee('65 pcs')->assertDontSee('50 pcs');
        $this->post($link, [
            'decision' => 'approve',
            'checklist' => array_fill_keys(array_keys(config('contoh.design_checklist')), '1'),
        ])->assertRedirect($link);
        $this->assertSame('QC', $order->refresh()->current_stage);
    }

    public function test_new_design_file_keeps_the_link_and_pin_but_not_a_decision_on_the_old_file(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $order = Order::factory()->create(['type' => 'undangan_produksi', 'current_stage' => 'Design', 'acc_workflow' => [], 'design_owner' => 'Dina']);
        $toAcc = fn () => $this->patchJson(route('orders.stage', $order), ['stage' => 'ACC', 'version' => $order->refresh()->version, 'acc_duration_hours' => 24])->assertOk();
        $upload = function () use ($order): array {
            $this->post(route('orders.design.store', $order), ['version' => $order->refresh()->version,
                'design' => UploadedFile::fake()->createWithContent('final.pdf', "%PDF-1.4\n%%EOF")])->assertSessionHasNoErrors();

            return $this->getJson(route('orders.design.share', $order->refresh()))->assertOk()->json();
        };
        $version = fn (): string => substr(hash('sha256', $order->refresh()->design_review['path']), 0, 16);
        $toAcc();
        $first = $upload();
        $oldVersion = $version();
        $this->assertSame($first, $upload());

        $unlocked = $this->post($order->designReviewUrl('design.unlock'), ['pin' => $first['pin']])->assertRedirect($first['link']);
        $cookie = config('session.cookie');
        $this->withCookie($cookie, $unlocked->getCookie($cookie)->getValue());
        $this->get($first['link'])->assertOk()->assertSee('value="'.$version().'"', false);
        $revise = fn (string $design) => $this->post($first['link'], ['decision' => 'revise', 'revision_notes' => 'Perbaiki nama', 'design_version' => $design]);
        $revise($oldVersion)->assertRedirect($first['link'])->assertSessionHasErrors('design_version');
        $this->post($first['link'], ['decision' => 'revise', 'revision_notes' => 'Perbaiki nama'])->assertSessionHasErrors('design_version');
        $this->assertSame('ACC', $order->refresh()->current_stage);
        $revise($version())->assertRedirect($first['link'])->assertSessionHasNoErrors();
        $this->assertSame('Design', $order->refresh()->current_stage);

        $toAcc();
        $this->assertSame($first, $upload());
        $this->assertSame('pending', $order->design_review['status']);
        $this->get($first['link'])->assertOk();
    }

    public function test_design_upload_accepts_30_mb_and_explains_a_larger_file_next_to_the_field(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['type' => 'undangan_produksi', 'current_stage' => 'ACC', 'version' => 1]);
        $upload = fn (int $kilobytes) => $this->from(route('orders.show', $order))->followingRedirects()->post(route('orders.design.store', $order), [
            'version' => 1, 'deadline' => today()->addDay()->toDateString(), 'design' => UploadedFile::fake()->create('final.pdf', $kilobytes, 'application/pdf'),
        ]);
        $upload(30721)->assertOk()->assertSee('File desain melebihi 30 MB.')
            ->assertSee('role="alert" >File desain melebihi 30 MB.', false);
        $this->assertNull($order->refresh()->design_review);
        $upload(30720)->assertOk()->assertSee('File diunggah.');
        $this->assertNotNull($order->refresh()->design_review);
    }

    public function test_adopting_new_acc_invalidates_the_legacy_link_without_a_pin(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['type' => 'undangan_produksi', 'current_stage' => 'ACC']);
        $this->post(route('orders.design.store', $order), [
            'version' => 1, 'deadline' => today()->addDay()->toDateString(),
            'design' => UploadedFile::fake()->createWithContent('final.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $oldLink = $order->fresh()->designReviewUrl();
        $this->get($oldLink)->assertOk();

        $this->patchJson(route('orders.stage', $order), ['stage' => 'Design', 'version' => 2])->assertOk();
        $this->patchJson(route('orders.stage', $order), ['stage' => 'ACC', 'version' => 3, 'acc_duration_hours' => 24])->assertOk();
        Auth::logout();

        $this->get($oldLink)->assertNotFound();
        $this->post($oldLink, [
            'decision' => 'approve', 'checklist' => array_fill_keys(array_keys(config('contoh.design_checklist')), '1'),
        ])->assertNotFound();
        $this->assertSame('ACC', $order->fresh()->current_stage);
    }

    public function test_admin_can_activate_pin_for_pending_legacy_acc_without_uploading_the_design_again(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['type' => 'undangan_produksi', 'current_stage' => 'ACC']);
        $this->post(route('orders.design.store', $order), [
            'version' => 1, 'deadline' => today()->addDay()->toDateString(),
            'design' => UploadedFile::fake()->createWithContent('undangan.png', base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j7p8AAAAASUVORK5CYII=',
            )),
        ])->assertSessionHasNoErrors();
        $order->refresh();
        $oldLink = $order->designReviewUrl();
        $path = $order->design_review['path'];
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Aktifkan ACC dengan PIN');

        $this->patchJson(route('orders.design.renew', $order), ['version' => 2, 'acc_duration_hours' => 24])
            ->assertOk()->assertJsonPath('acc_timing.color', 'green');
        $order->refresh();
        $this->assertSame($path, $order->design_review['path']);
        $share = $this->getJson(route('orders.design.share', $order))->assertOk()->json();
        Auth::logout();
        $this->get($oldLink)->assertNotFound();
        $this->get($share['link'])->assertOk()->assertSee('name="pin"', false)->assertDontSee('data-signature-pad', false);
        $response = $this->post($order->designReviewUrl('design.unlock'), ['pin' => $share['pin']])->assertRedirect($share['link']);
        $cookie = config('session.cookie');
        $this->withCookie($cookie, $response->getCookie($cookie)->getValue());
        $this->get($share['link'])->assertOk()->assertSee('<img src="', false)->assertSee('Nama lengkap')->assertSee('data-signature-pad', false);
        $this->get($order->designReviewUrl('design.preview'))->assertOk()->assertHeader('Content-Type', 'image/png');
    }
}
