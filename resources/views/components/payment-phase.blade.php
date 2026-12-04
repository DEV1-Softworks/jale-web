@props(['phase'])

@php
// The word and the sign say the state; the colour only supports them.
[$sign, $classes] = match ($phase) {
    \App\Enums\PaymentPhase::Sending => ['⏳', 'border-blue-700 bg-blue-50 text-blue-900'],
    \App\Enums\PaymentPhase::Waiting => ['⏳', 'border-indigo-700 bg-indigo-50 text-indigo-900'],
    \App\Enums\PaymentPhase::Paid => ['✓', 'border-green-700 bg-green-50 text-green-900'],
    \App\Enums\PaymentPhase::Unknown, \App\Enums\PaymentPhase::AmountMismatch => ['⚠', 'border-amber-700 bg-amber-50 text-amber-900'],
    \App\Enums\PaymentPhase::Lapsed, \App\Enums\PaymentPhase::Expired => ['✕', 'border-gray-500 bg-gray-100 text-gray-800'],
    \App\Enums\PaymentPhase::Failed => ['✕', 'border-red-700 bg-red-50 text-red-900'],
};
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-semibold '.$classes]) }}>
    <span aria-hidden="true">{{ $sign }}</span> {{ $phase->label() }}
</span>
