<x-app-layout>
    <x-slot name="header">
        <div class="flex items-start justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $quote->title }}</h2>

            <x-quote-status :status="$quote->status" />
        </div>
    </x-slot>

    {{-- While the next step is the client's, the page asks the server every
         few seconds whether anything changed (resources/js/payment-status.js). --}}
    <div
        class="py-6 sm:py-12"
        @if ($quote->awaitsTheClient())
            x-data="paymentStatus"
            data-url="{{ route('quotes.status', $quote) }}"
            data-state="{{ $quote->stateFingerprint() }}"
        @endif
    >
        <div class="max-w-2xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            @if (session('status') === 'quote-saved')
                <p role="status" class="rounded-md border border-green-700 bg-green-50 p-3 text-sm font-medium text-green-900">
                    ✓ Cotización guardada.
                </p>
            @elseif (session('status') === 'quote-cancelled')
                <p role="status" class="rounded-md border border-green-700 bg-green-50 p-3 text-sm font-medium text-green-900">
                    ✓ Cotización cancelada.
                </p>
            @endif

            @if (session('error'))
                <p role="alert" class="rounded-md border border-red-700 bg-red-50 p-3 text-sm font-medium text-red-900">
                    ✕ {{ session('error') }}
                </p>
            @endif

            @if ($quote->status->isSendable())
                <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="enviar">
                    <h3 id="enviar" class="text-lg font-semibold text-gray-900">
                        {{ $quote->status === \App\Enums\QuoteStatus::Draft ? 'Envíala a tu cliente' : 'Esperando a tu cliente' }}
                    </h3>

                    <p class="mt-1 text-sm text-gray-600">
                        Se abre WhatsApp con el mensaje y el enlace listos para {{ $quote->client_name }}. Solo tienes que enviarlo.
                    </p>

                    <form method="POST" action="{{ route('quotes.send', $quote) }}" class="mt-4">
                        @csrf

                        <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                            {{ $quote->status === \App\Enums\QuoteStatus::Draft ? 'Enviar por WhatsApp' : 'Enviar otra vez por WhatsApp' }}
                        </button>
                    </form>

                    <p class="mt-3 break-all text-xs text-gray-600">
                        Enlace para tu cliente: {{ $quote->publicUrl() }}
                    </p>

                    @unless ($canCharge)
                        <p class="mt-3 rounded-md border border-amber-700 bg-amber-50 p-3 text-sm text-amber-900">
                            Aviso: todavía no puedes cobrar con CoDi. Tu cliente podrá ver la cotización, pero no pagarla.
                            <a href="{{ route('pey-connection.show') }}" class="font-semibold underline">Conectar mi cuenta de Pey</a>
                        </p>
                    @endunless
                </section>
            @endif

            @include('quotes.partials.payments')

            @if ($quote->hasReceipt())
                <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="recibo">
                    <h3 id="recibo" class="text-lg font-semibold text-gray-900">Recibo</h3>

                    <p class="mt-1 text-sm text-gray-600">
                        Lo acordado y los pagos confirmados, para ti y para tu cliente. No muestra teléfonos.
                    </p>

                    <a href="{{ $quote->receiptUrl() }}" class="mt-4 flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                        Ver recibo
                    </a>

                    <form method="POST" action="{{ route('quotes.send-receipt', $quote) }}" class="mt-2">
                        @csrf

                        <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                            Enviar recibo por WhatsApp
                        </button>
                    </form>
                </section>
            @endif

            <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="cliente">
                <h3 id="cliente" class="text-lg font-semibold text-gray-900">Cliente</h3>

                <p class="mt-1 text-gray-800">{{ $quote->client_name }}</p>
                <p class="text-sm text-gray-600">{{ $quote->maskedClientPhone() }}</p>

                @if ($quote->accepted_at)
                    <p class="mt-3 text-sm text-gray-800">
                        Aceptó como <span class="font-medium">{{ $quote->accepted_name }}</span>
                        ({{ $quote->maskedAcceptedPhone() }}) el @localtime($quote->accepted_at).
                    </p>
                @elseif ($quote->viewed_at)
                    <p class="mt-3 text-sm text-gray-600">La abrió el @localtime($quote->viewed_at).</p>
                @endif
            </section>

            <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="conceptos">
                <h3 id="conceptos" class="text-lg font-semibold text-gray-900">Conceptos</h3>

                <ul class="mt-3 divide-y divide-gray-200">
                    @foreach ($quote->items as $item)
                        <li class="flex items-start justify-between gap-3 py-3">
                            <div>
                                <p class="text-gray-900">{{ $item->description }}</p>
                                <p class="text-sm text-gray-600">
                                    {{ $item->kind->label() }} · {{ $item->quantity }} × @money($item->unit_price_centavos)
                                </p>
                            </div>

                            <p class="shrink-0 font-medium text-gray-900">@money($item->totalCentavos())</p>
                        </li>
                    @endforeach
                </ul>

                <dl class="mt-3 space-y-1 border-t border-gray-300 pt-3 text-sm text-gray-800">
                    <div class="flex justify-between text-base font-semibold text-gray-900">
                        <dt>Total</dt>
                        <dd>@money($quote->total_centavos)</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>Anticipo ({{ $quote->deposit_percent }}%)</dt>
                        <dd>@money($quote->deposit_centavos)</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>Saldo</dt>
                        <dd>@money($quote->balance_centavos)</dd>
                    </div>
                </dl>

                <p class="mt-3 text-sm text-gray-600">
                    Vigente hasta @localdate($quote->valid_until)
                    @if ($quote->status->isSendable() && $quote->validityHasPassed())
                        <span class="font-semibold text-red-700">· Ya venció</span>
                    @endif
                </p>

                @if ($quote->notes)
                    <p class="mt-3 whitespace-pre-line break-words text-sm text-gray-800">{{ $quote->notes }}</p>
                @endif
            </section>

            @if ($quote->status->isEditable())
                <a href="{{ route('quotes.edit', $quote) }}" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                    Editar
                </a>
            @endif

            <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="historial">
                <h3 id="historial" class="text-lg font-semibold text-gray-900">Historial</h3>

                <ol class="mt-3 space-y-2 text-sm">
                    @foreach ($quote->events as $event)
                        <li class="flex items-start justify-between gap-3">
                            <span class="text-gray-800">
                                {{ $event->type->label() }}
                                @if ($event->detail())
                                    <span class="block text-xs text-gray-600">{{ $event->detail() }}</span>
                                @endif
                            </span>
                            <time datetime="{{ $event->created_at?->toIso8601String() }}" class="shrink-0 text-xs text-gray-600">
                                @if ($event->created_at)
                                    @localtime($event->created_at)
                                @endif
                            </time>
                        </li>
                    @endforeach
                </ol>
            </section>

            @if ($quote->status->isCancellable())
                <details class="rounded-lg bg-white p-5 shadow-sm">
                    <summary class="min-h-[44px] cursor-pointer text-sm font-medium text-red-700">Cancelar esta cotización</summary>

                    <p class="mt-2 text-sm text-gray-600">
                        Tu cliente ya no podrá aceptarla ni pagarla. No se puede deshacer.
                    </p>

                    <form method="POST" action="{{ route('quotes.cancel', $quote) }}" class="mt-3">
                        @csrf

                        <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-red-700 bg-white px-4 py-3 text-base font-semibold text-red-700 hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2">
                            Sí, cancelar la cotización
                        </button>
                    </form>
                </details>
            @endif

            <a href="{{ route('quotes.index') }}" class="inline-flex min-h-[44px] items-center text-sm text-gray-700 underline">
                ← Todas las cotizaciones
            </a>
        </div>
    </div>
</x-app-layout>
