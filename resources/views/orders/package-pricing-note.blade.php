@if($packagePricing)
    <span class="subline">{{ intdiv($quantity, $packagePricing['quantity']) }} paket &times; {{ $packagePricing['quantity'] }} barang @ {{ \App\Support\Format::money($packagePricing['price']) }} + {{ $quantity % $packagePricing['quantity'] }} barang @ {{ \App\Support\Format::money($unitPrice) }}</span>
@endif
