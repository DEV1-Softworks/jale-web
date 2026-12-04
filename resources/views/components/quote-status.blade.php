@props(['status'])

@php
// The word says the state; the colour only supports it.
$classes = match ($status) {
    \App\Enums\QuoteStatus::Draft => 'border-gray-500 bg-gray-100 text-gray-800',
    \App\Enums\QuoteStatus::Sent => 'border-blue-700 bg-blue-50 text-blue-900',
    \App\Enums\QuoteStatus::Accepted => 'border-indigo-700 bg-indigo-50 text-indigo-900',
    \App\Enums\QuoteStatus::DepositPaid, \App\Enums\QuoteStatus::Paid => 'border-green-700 bg-green-50 text-green-900',
    \App\Enums\QuoteStatus::BalanceRequested => 'border-amber-700 bg-amber-50 text-amber-900',
    \App\Enums\QuoteStatus::Cancelled, \App\Enums\QuoteStatus::Expired => 'border-red-700 bg-red-50 text-red-900',
};
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold '.$classes]) }}>
    {{ $status->label() }}
</span>
