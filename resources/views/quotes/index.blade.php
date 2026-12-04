<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Cotizaciones</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-2xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <a href="{{ route('quotes.create') }}" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Nueva cotización
            </a>

            @forelse ($quotes as $quote)
                <article class="rounded-lg bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="text-base font-semibold text-gray-900">
                            <a href="{{ route('quotes.show', $quote) }}" class="underline">{{ $quote->title }}</a>
                        </h3>

                        <x-quote-status :status="$quote->status" />
                    </div>

                    <p class="mt-1 text-sm text-gray-600">{{ $quote->client_name }}</p>

                    @if ($quote->new_payments_count > 0)
                        <p class="mt-2 text-sm font-semibold text-green-800">● {{ $quote->new_payments_count === 1 ? 'Pago nuevo' : 'Pagos nuevos' }}</p>
                    @endif

                    <div class="mt-3 flex items-end justify-between text-sm">
                        <p class="text-gray-600">Vigente hasta @localdate($quote->valid_until)</p>
                        <p class="text-base font-semibold text-gray-900">@money($quote->total_centavos)</p>
                    </div>
                </article>
            @empty
                <div class="rounded-lg bg-white p-5 text-sm text-gray-600 shadow-sm">
                    Todavía no tienes cotizaciones. Arma la primera y envíala por WhatsApp.
                </div>
            @endforelse

            {{ $quotes->links() }}
        </div>
    </div>
</x-app-layout>
