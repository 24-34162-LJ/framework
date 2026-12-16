{{--
    FILE PURPOSE
    File   : resources/views/components/currency-note.blade.php
    Feature: Display currency
    Purpose: Under every page, when amounts are shown in another currency: the rate used and its date.
--}}

@php
    $fxCurrency = \App\Support\Money::currency();
    $fxRates = app(\App\Services\ExchangeRates::class);
@endphp

@if ($fxCurrency !== 'PHP')
    @php
        $fxRate = $fxRates->rate($fxCurrency);
        $fxDate = $fxRates->date();
    @endphp
    <p class="currency-note" role="note">
        {{ __('Amounts shown in :currency at the European Central Bank rate', ['currency' => $fxCurrency]) }}
        1 {{ $fxCurrency }} = ₱{{ number_format(1 / $fxRate, 1 / $fxRate < 10 ? 4 : 2) }}{{ $fxDate ? ' (' . \Illuminate\Support\Carbon::parse($fxDate)->translatedFormat('M j, Y') . ')' : '' }}.
        {{ __('Bills and payments are recorded in PHP; hover an amount to see it in pesos.') }}
    </p>
@endif
