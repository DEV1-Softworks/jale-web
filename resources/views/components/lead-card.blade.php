@props(['lead', 'linked' => false])

{{-- The phone is shown masked. The buttons carry the full number so the
     worker can answer without it sitting on the screen. --}}
<article {{ $attributes->merge(['class' => 'rounded-lg bg-white p-5 shadow-sm']) }}>
    <header class="flex items-start justify-between gap-3">
        <div>
            <h3 class="text-base font-semibold text-gray-900">
                @if ($linked)
                    <a href="{{ route('leads.show', $lead) }}" class="underline">{{ $lead->name }}</a>
                @else
                    {{ $lead->name }}
                @endif
            </h3>
            <p class="text-sm text-gray-600">{{ $lead->maskedPhone() }}</p>
        </div>

        <time datetime="{{ $lead->created_at?->toIso8601String() }}" class="shrink-0 text-xs text-gray-600">
            @if ($lead->created_at)
                @localtime($lead->created_at)
            @endif
        </time>
    </header>

    <p class="mt-3 whitespace-pre-line break-words text-sm text-gray-800">{{ $lead->message }}</p>

    <div class="mt-4 grid grid-cols-2 gap-3">
        <a href="https://wa.me/{{ \App\Support\Phone::international($lead->phone) }}" rel="noopener noreferrer" class="flex min-h-[44px] items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-sm font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
            WhatsApp
        </a>

        <a href="tel:+{{ \App\Support\Phone::international($lead->phone) }}" class="flex min-h-[44px] items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
            Llamar
        </a>
    </div>

    <a href="{{ route('quotes.create', ['lead' => $lead->ulid]) }}" class="mt-3 flex min-h-[44px] items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
        Hacerle una cotización
    </a>
</article>
