<?php

namespace App\Http\Requests;

use App\Services\BankAccounts;
use App\Support\OrderCosts;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('product_source')) {
            $this->merge(['product_source' => $this->filled('product_id') || $this->input('type') !== 'lainnya' ? 'catalog' : 'custom']);
        }
        foreach (['addons', 'rentals'] as $group) {
            $rows = $this->input($group);
            if (is_array($rows)) {
                $this->merge([$group => array_values(array_filter($rows, fn ($row): bool => ! is_array($row) || ! empty($row['id'])))]);
            }
        }
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $requiresDesigner = $this->isMethod('POST') && $this->input('type') === 'undangan_produksi';

        return [
            'request_token' => [$this->isMethod('POST') ? 'required' : 'nullable', 'uuid'],
            'version' => [$this->isMethod('POST') ? 'nullable' : 'required', 'integer', 'min:1'],
            'design_owner' => ['nullable', Rule::requiredIf($requiresDesigner), 'string', 'max:150'],
            'cost_lines' => ['sometimes', 'array', 'max:50'],
            ...OrderCosts::rules(),
            'customer_name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'type' => ['required', Rule::in(array_keys(config('contoh.types')))],
            'product_source' => ['required', 'string', Rule::in(['catalog', 'custom'])],
            'product_id' => ['exclude_if:product_source,custom', 'nullable', 'required_if:product_source,catalog', 'integer', 'exists:products,id'],
            'product_name' => ['nullable', 'required_if:product_source,custom', 'string', 'max:180'],
            'use_package_pricing' => ['sometimes', 'boolean'],
            'package_quote' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{1,7}:[0-9]{1,13}$/'],
            'additional_items' => ['nullable', 'array', 'max:50'],
            'additional_items.*' => ['array:id,product_source,fee_scope,product_id,product_name,quantity,unit_price,unit_cost,use_package_pricing,package_quote'],
            'additional_items.*.id' => ['nullable', 'uuid', 'distinct'],
            'additional_items.*.product_source' => ['required', 'string', Rule::in(['catalog', 'custom', 'fee'])],
            'additional_items.*.fee_scope' => ['exclude_unless:additional_items.*.product_source,fee', 'sometimes', 'required', 'string', Rule::in(['internal', 'customer'])],
            'additional_items.*.product_id' => ['exclude_if:additional_items.*.product_source,custom,fee', 'nullable', 'required_if:additional_items.*.product_source,catalog', 'integer', 'min:1'],
            'additional_items.*.product_name' => ['nullable', 'required_if:additional_items.*.product_source,custom,fee', 'string', 'max:180'],
            'additional_items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'additional_items.*.unit_price' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'additional_items.*.unit_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'additional_items.*.use_package_pricing' => ['sometimes', 'boolean'],
            'additional_items.*.package_quote' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{1,7}:[0-9]{1,13}$/'],
            'order_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'event_date' => ['nullable', 'date_format:Y-m-d'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_price' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'unit_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'express_name' => ['nullable', 'string', 'max:80'],
            'express_percent' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'total_override' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'dp_target' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'dp_received' => ['nullable', 'boolean'],
            'initial_payment' => ['sometimes', 'required', 'string', Rule::in(['none', 'DP', 'Pelunasan'])],
            'payment_date' => ['nullable', Rule::requiredIf(in_array($this->input('initial_payment'), ['DP', 'Pelunasan'], true) || (! $this->has('initial_payment') && $this->boolean('dp_received'))), 'date_format:Y-m-d'],
            'payment_notes' => ['nullable', 'string', 'max:1000'],
            'payment_updates' => [$this->isMethod('POST') ? 'prohibited' : 'sometimes', 'array'],
            'payment_updates.*' => ['array:id,amount,original_amount'],
            'payment_updates.*.id' => ['required', 'integer', 'distinct'],
            'payment_updates.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'payment_updates.*.original_amount' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'supplier_express_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'supplier_addon_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'supplier_shipping_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'estimated_arrival_date' => ['nullable', 'date_format:Y-m-d'],
            'mitra_due_date' => ['nullable', 'date_format:Y-m-d'],
            'bank_key' => ['nullable', Rule::in(array_keys(app(BankAccounts::class)->options($this->route('order')?->bank_key)))],
            'notes' => ['nullable', 'string', 'max:5000'],
            'addons' => ['nullable', 'array', 'max:50'],
            'addons.*' => ['array:id,quantity'],
            'addons.*.id' => ['nullable', 'integer', 'distinct', 'exists:addons,id'],
            'addons.*.quantity' => ['required_with:addons.*.id', 'integer', 'min:1', 'max:1000000'],
            'rentals' => ['nullable', 'array', 'max:50'],
            'rentals.*' => ['array:id,quantity'],
            'rentals.*.id' => ['nullable', 'integer', 'distinct', 'exists:rental_items,id'],
            'rentals.*.quantity' => ['required_with:rentals.*.id', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'required_unless' => ':attribute wajib dipilih.', 'required_if' => ':attribute wajib diisi.', 'min' => ':attribute minimal :min.', 'max' => ':attribute maksimal :max.', 'exists' => ':attribute tidak ditemukan.', 'integer' => ':attribute harus berupa bilangan bulat.', 'date_format' => ':attribute harus berupa tanggal yang sah.', 'in' => ':attribute tidak valid.', 'order_date.before_or_equal' => 'Tanggal order tidak boleh melewati hari ini.'];
    }

    public function attributes(): array
    {
        return ['design_owner' => 'Penanggung jawab desain', 'customer_name' => 'Nama pelanggan', 'product_source' => 'Pilihan barang', 'product_id' => 'Produk', 'type' => 'Jenis produk', 'order_date' => 'Tanggal order', 'product_name' => 'Nama item', 'event_date' => 'Tanggal acara', 'quantity' => 'Kuantitas', 'unit_price' => 'Harga satuan', 'payment_date' => 'Tanggal pembayaran', 'dp_target' => 'Target DP', 'payment_updates' => 'Koreksi pembayaran', 'payment_updates.*.amount' => 'Nominal pembayaran', 'additional_items' => 'Barang tambahan', 'additional_items.*.product_name' => 'Nama barang tambahan', 'additional_items.*.quantity' => 'Kuantitas barang tambahan', 'additional_items.*.unit_price' => 'Harga barang tambahan'];
    }
}
