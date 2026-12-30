<?php

namespace App\Http\Controllers;

use App\Models\RentalBooking;
use App\Models\RentalItem;
use App\Services\Pricing;
use App\Services\RentalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RentalController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['tab' => ['nullable', Rule::in(['outstanding', 'all', 'inventory'])], 'edit' => 'nullable|integer|exists:rental_items,id']);
        $items = RentalItem::withSum(['bookings as outstanding_quantity' => fn ($query) => $query->whereNull('returned_at')], 'quantity')->orderBy('name')->get();
        $bookings = RentalBooking::with(['item', 'order'])->when($request->input('tab', 'outstanding') === 'outstanding', fn ($query) => $query->whereNull('returned_at'))->orderBy('event_date')->paginate(20)->withQueryString();
        $editing = $request->filled('edit') ? $items->firstWhere('id', (int) $request->edit) : null;
        $stats = ['total' => RentalBooking::count(), 'outstanding' => RentalBooking::whereNull('returned_at')->count(), 'returned' => RentalBooking::whereNotNull('returned_at')->count(), 'units' => RentalBooking::whereNull('returned_at')->sum('quantity')];

        return view('rentals.index', compact('items', 'bookings', 'editing', 'stats'));
    }

    public function saveItem(Request $request, ?RentalItem $item = null): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:180', 'category' => ['required', Rule::in(['hantaran', 'pokok_telur'])], 'total_quantity' => 'required|integer|min:0|max:1000000', 'unit_price' => 'required|integer|min:0|max:1000000000', 'active' => 'nullable|boolean']);
        DB::transaction(function () use ($request, $data, $item): void {
            $record = $item ? RentalItem::lockForUpdate()->findOrFail($item->id) : new RentalItem;
            if ($item && $data['total_quantity'] < $record->bookings()->whereNull('returned_at')->sum('quantity')) {
                throw ValidationException::withMessages(['total_quantity' => 'Jumlah inventaris tidak boleh kurang dari unit yang belum kembali.']);
            }
            $record->fill($data);
            $record->active = $request->boolean('active');
            $record->save();
        });

        return to_route('rentals.index', ['tab' => 'inventory'])->with('success', 'Inventaris rental disimpan.');
    }

    public function store(Request $request, RentalService $service): RedirectResponse
    {
        $data = $request->validate(['rental_item_id' => 'required|integer|exists:rental_items,id', 'quantity' => 'required|integer|min:1|max:1000000', 'event_date' => 'required|date_format:Y-m-d', 'customer_name' => 'required|string|max:150', 'order_number' => 'nullable|string|max:60', 'notes' => 'nullable|string|max:2000']);
        if (! empty($data['order_number'])) {
            $data['notes'] = 'Nomor order: '.$data['order_number'].($data['notes'] ?? '' ? ' · '.$data['notes'] : '');
        }
        DB::transaction(fn () => $service->book($data), 3);

        return to_route('rentals.index')->with('success', 'Peminjaman berhasil dicatat.');
    }

    public function returned(RentalBooking $booking): RedirectResponse
    {
        DB::transaction(function () use ($booking): void {
            RentalItem::whereKey($booking->rental_item_id)->lockForUpdate()->first();
            $current = RentalBooking::lockForUpdate()->findOrFail($booking->id);
            if (! $current->returned_at) {
                $current->update(['returned_at' => now()]);
            }
        });

        return back()->with('success', 'Pengembalian wadah tercatat.');
    }

    public function destroy(RentalBooking $booking, Pricing $pricing): RedirectResponse
    {
        DB::transaction(function () use ($booking, $pricing): void {
            $order = $booking->order()->lockForUpdate()->first();
            $booking->delete();
            if ($order) {
                $rentalTotal = (int) $order->rentalBookings()->get()->sum(fn ($line): int => $line->quantity * $line->unit_price);
                $totals = $pricing->calculate($order->quantity, $order->unit_price, $order->addons->toArray(), $order->express_percent, $rentalTotal, $order->total_override, $order->additional_items ?? [], $order->package_pricing, $order->refunded_total);
                if ($totals['grand_total'] < 0 || $totals['grand_total'] < $order->paid_total) {
                    throw ValidationException::withMessages(['rentals' => 'Peminjaman tidak dapat dihapus karena total baru kurang dari pembayaran yang tercatat.']);
                }
                $order->fill($totals);
                $order->dp_target = min($order->dp_target, $totals['grand_total']);
                $order->version++;
                $order->save();
            }
        });

        return back()->with('success', 'Peminjaman dihapus. Tagihan order terkait diperbarui.');
    }
}
