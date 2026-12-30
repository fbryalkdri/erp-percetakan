<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\BankAccount;
use App\Models\Order;
use App\Models\User;
use App\Support\Format;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class DisplayEncodingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_display_separators_survive_a_copy_that_replaces_non_ascii_source_characters(): void
    {
        $this->actingAs(User::factory()->create());
        config(['contoh.banks' => []]);
        $bank = BankAccount::factory()->create(['name' => 'BCA', 'account' => '00123456789']);
        $order = Order::factory()->create(['bank_key' => $bank->key, 'customer_name' => "Pelanggan \u{00C9}lodie", 'event_date' => today()->toDateString()]);
        Appointment::create(['title' => 'Janji pengujian encoding', 'appointment_date' => today()->toDateString(), 'appointment_time' => '10:30']);
        $separator = " \u{00B7} ";

        foreach ([
            [route('dashboard', ['type' => $order->type]), $order->product_name.$separator.number_format($order->quantity, 0, ',', '.').' unit'],
            [route('orders.index'), $order->type_label.$separator.number_format($order->quantity, 0, ',', '.').' unit'],
            [route('orders.create'), 'BCA'.$separator.$bank->account],
            [route('orders.edit', $order), 'BCA'.$separator.$bank->account],
            [route('orders.invoice', $order), 'BCA'.$separator.$bank->account],
            [route('invoices.combined', ['orders' => [$order->id]]), 'BCA'.$separator.$bank->account],
            [route('appointments.index'), 'Hari ini'.$separator.Format::date(today())],
        ] as [$url, $expectedText]) {
            $response = $this->get($url)->assertOk();
            $view = $response->original;
            $original = html_entity_decode($response->getContent(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertTrue(str_contains($original, $expectedText), 'The baseline is missing expected text in '.$view->name());
            $source = mb_convert_encoding(file_get_contents($view->getPath()), 'ASCII', 'UTF-8');
            $rendered = Blade::render($source, $view->getData(), deleteCachedView: true);
            $decoded = html_entity_decode($rendered, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertTrue(str_contains($decoded, $expectedText), 'Display punctuation was corrupted in '.$view->name());
            if (in_array($view->name(), ['orders.edit', 'invoices.show'], true)) {
                $this->assertTrue(str_contains($decoded, $order->customer_name), 'Customer text must retain its Unicode characters.');
            }
        }
    }

    public function test_edit_order_subtitle_keeps_customer_markup_as_text(): void
    {
        $this->actingAs(User::factory()->create());
        $name = '<b data-customer-markup="1">Pelanggan & pasangan</b>';
        $order = Order::factory()->create(['customer_name' => $name]);
        $html = $this->get(route('orders.edit', $order))->assertOk()->getContent();

        $this->assertFalse(str_contains($html, '<b data-customer-markup="1">'), 'Customer text was rendered as HTML in the edit subtitle.');
        $this->assertTrue(str_contains($html, e($name)));
    }

    public function test_the_new_invoice_document_keeps_its_punctuation_when_copied(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $response = $this->get(route('invoices.combined', ['orders' => [$order->id]]))->assertOk();
        $expected = $order->number." \u{00B7} ".$order->type_label;
        $this->assertTrue(str_contains(html_entity_decode($response->getContent(), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $expected));
        $source = mb_convert_encoding(file_get_contents(resource_path('views/invoices/document.blade.php')), 'ASCII', 'UTF-8');
        $rendered = Blade::render($source, $response->original->getData() + ['first' => $order], deleteCachedView: true);

        $this->assertTrue(str_contains(html_entity_decode($rendered, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $expected), 'The new invoice document lost its display separator.');
    }
}
