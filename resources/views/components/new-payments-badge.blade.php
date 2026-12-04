@props(['count'])

{{-- How many settled charges the worker has not looked at yet. A number
     and words for a screen reader; the colour only supports them. --}}
@if ($count > 0)
    <span {{ $attributes->merge(['class' => 'inline-flex min-w-[1.5rem] items-center justify-center rounded-full bg-green-700 px-1.5 py-0.5 text-xs font-semibold text-white']) }}>
        {{ $count }}<span class="sr-only"> {{ $count === 1 ? 'pago nuevo' : 'pagos nuevos' }}</span>
    </span>
@endif
