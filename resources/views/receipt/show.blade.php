<x-public-layout
    :title="'Recibo de '.$quote->title"
    :noindex="true"
>
    {{-- The receipt of an accepted quote: the agreement and the payments
         Pey confirmed. No phone number, no link to the quote, no script. --}}
    <header class="rounded-lg bg-white p-5 shadow-sm print:p-0 print:shadow-none">
        <p class="text-sm text-gray-600">Recibo · Folio {{ $quote->receiptNumber() }}</p>

        <h1 class="mt-1 break-words text-2xl font-semibold text-gray-900">{{ $quote->title }}</h1>

        <p class="mt-2 text-sm font-medium text-gray-900">Estado: {{ $quote->status->label() }}</p>

        @if ($cancelled)
            <p class="mt-3 rounded-md border border-red-700 bg-red-50 p-3 text-sm text-red-900">
                @if ($quote->cancelled_at)
                    ✕ Esta cotización fue cancelada el @localtime($quote->cancelled_at).
                @else
                    ✕ Esta cotización fue cancelada.
                @endif
            </p>
        @endif

        <dl class="mt-4 space-y-3 border-t border-gray-200 pt-4 text-sm">
            <div>
                <dt class="text-gray-600">Quien hace el trabajo</dt>
                <dd class="text-gray-900">
                    <a href="{{ route('public-profile.show', $worker) }}" class="font-semibold underline">{{ $worker->name }}</a>
                    · {{ $worker->trade?->label() }} · {{ $worker->zone }}
                </dd>
            </div>
            <div>
                <dt class="text-gray-600">Cliente</dt>
                <dd class="break-words text-gray-900">{{ $quote->accepted_name }}</dd>
            </div>
            <div>
                <dt class="text-gray-600">Aceptó la cotización</dt>
                <dd class="text-gray-900">@localtime($quote->accepted_at)</dd>
            </div>
        </dl>
    </header>

    <section class="mt-4 rounded-lg bg-white p-5 shadow-sm print:px-0 print:shadow-none" aria-labelledby="acordado">
        <h2 id="acordado" class="text-lg font-semibold text-gray-900">Lo acordado</h2>

        <ul class="mt-3 divide-y divide-gray-200">
            @foreach ($quote->items as $item)
                <li class="flex items-start justify-between gap-3 py-3">
                    <div>
                        <p class="break-words text-gray-900">{{ $item->description }}</p>
                        <p class="text-sm text-gray-600">
                            {{ $item->kind->label() }} · {{ $item->quantity }} × @money($item->unit_price_centavos)
                        </p>
                    </div>

                    <p class="shrink-0 font-medium text-gray-900">@money($item->totalCentavos())</p>
                </li>
            @endforeach
        </ul>

        <dl class="mt-3 space-y-1 border-t border-gray-300 pt-3 text-sm text-gray-800">
            <div class="flex justify-between text-lg font-semibold text-gray-900">
                <dt>Total</dt>
                <dd>@money($quote->total_centavos)</dd>
            </div>
            <div class="flex justify-between">
                <dt>Anticipo ({{ $quote->deposit_percent }}%)</dt>
                <dd>@money($quote->deposit_centavos)</dd>
            </div>
            <div class="flex justify-between">
                <dt>Saldo al terminar</dt>
                <dd>@money($quote->balance_centavos)</dd>
            </div>
        </dl>

        @if ($quote->notes)
            <p class="mt-3 whitespace-pre-line break-words text-sm text-gray-800">{{ $quote->notes }}</p>
        @endif
    </section>

    <section class="mt-4 rounded-lg bg-white p-5 shadow-sm print:px-0 print:shadow-none" aria-labelledby="pagos">
        <h2 id="pagos" class="text-lg font-semibold text-gray-900">Pagos</h2>

        @if ($receipt->payments === [])
            <p class="mt-1 text-sm text-gray-700">Todavía no hay pagos confirmados.</p>
        @else
            <ul class="mt-3 divide-y divide-gray-200">
                @foreach ($receipt->payments as $payment)
                    <li class="py-3">
                        <div class="flex items-start justify-between gap-3">
                            <p class="text-gray-900">✓ {{ $payment->kind->label() }} pagado</p>
                            <p class="shrink-0 font-medium text-gray-900">@money($payment->amount_centavos)</p>
                        </div>

                        <p class="text-sm text-gray-600">
                            {{ $payment->method->label() }}
                            @if ($payment->paid_at)
                                · @localtime($payment->paid_at)
                            @endif
                        </p>

                        @if ($payment->pey_transaction_id)
                            <p class="mt-1 break-all text-xs text-gray-600">
                                Transacción en Pey: <span class="font-mono">{{ $payment->pey_transaction_id }}</span>
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        <dl class="mt-3 space-y-1 border-t border-gray-300 pt-3 text-sm text-gray-800">
            <div class="flex justify-between">
                <dt>Pagado</dt>
                <dd>@money($receipt->paidCentavos)</dd>
            </div>
            @unless ($cancelled)
                <div class="flex justify-between text-base font-semibold text-gray-900">
                    <dt>Por pagar</dt>
                    <dd>@money($receipt->pendingCentavos)</dd>
                </div>
            @endunless
        </dl>

        @if ($receipt->extraCentavos > 0)
            <p class="mt-3 rounded-md border border-amber-700 bg-amber-50 p-3 text-sm text-amber-900">
                ⚠ Se pagaron @money($receipt->extraCentavos) de más. Acuérdalo con {{ $worker->name }}.
            </p>
        @endif
    </section>

    <div class="mt-4 space-y-2 px-1 text-xs text-gray-600">
        <p>
            Los pagos se hicieron con CoDi, directo a la cuenta de {{ $worker->name }}. Jale no recibe ni guarda el dinero.
        </p>
        <p>Este recibo no es una factura ni un comprobante fiscal.</p>
        <p>Consultado el @localtime(now()).</p>
        <p class="print:hidden">
            Para guardarlo o imprimirlo, usa la opción «Imprimir» o «Compartir» del menú de tu navegador.
        </p>
    </div>
</x-public-layout>
