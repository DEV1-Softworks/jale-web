@php
    use App\Enums\PaymentPhase;
    use App\Enums\QuoteStatus;
@endphp

{{-- The charges of a quote the client accepted, and the step to ask for the balance. --}}
@if ($quote->status->isAccepted())
    <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="cobros">
        <h3 id="cobros" class="text-lg font-semibold text-gray-900">Cobros</h3>

        @if ($quote->status === QuoteStatus::Accepted)
            <p class="mt-1 text-sm text-gray-600">
                Tu cliente paga el anticipo de @money($quote->deposit_centavos) desde su enlace. Aquí verás cuando pida el cobro.
            </p>
        @elseif ($quote->status === QuoteStatus::DepositPaid)
            <p class="mt-1 text-sm text-gray-600">
                El anticipo está pagado. Cuando termines el trabajo, pide el saldo de @money($quote->balance_centavos).
                Se abre WhatsApp con el mensaje y el enlace listos.
            </p>

            <form method="POST" action="{{ route('quotes.request-balance', $quote) }}" class="mt-4">
                @csrf

                <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                    Pedir el saldo por WhatsApp
                </button>
            </form>
        @elseif ($quote->status === QuoteStatus::Paid)
            <p class="mt-1 text-sm text-gray-600">
                ✓ Tu cliente pagó todo: @money($quote->total_centavos). El dinero llegó directo a tu cuenta.
            </p>
        @elseif ($quote->status === QuoteStatus::BalanceRequested)
            <p class="mt-1 text-sm text-gray-600">
                Pediste el saldo de @money($quote->balance_centavos). Tu cliente lo paga desde su enlace.
            </p>

            <form method="POST" action="{{ route('quotes.request-balance', $quote) }}" class="mt-4">
                @csrf

                <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                    Enviar otra vez por WhatsApp
                </button>
            </form>
        @endif

        @if (! $canCharge && ! $quote->status->isFinal())
            <p class="mt-3 rounded-md border border-amber-700 bg-amber-50 p-3 text-sm text-amber-900">
                Aviso: ahora no puedes cobrar con CoDi, así que tu cliente no puede pagar.
                <a href="{{ route('pey-connection.show') }}" class="font-semibold underline">Revisar mi cuenta de Pey</a>
            </p>
        @endif

        @if ($quote->payments->isNotEmpty())
            <ul class="mt-3 divide-y divide-gray-200">
                @foreach ($quote->payments->reverse() as $payment)
                    <li class="py-3">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-gray-900">{{ $payment->kind->label() }} · @money($payment->amount_centavos)</p>
                                <p class="text-sm text-gray-600">
                                    {{ $payment->method->label() }}
                                    @if ($payment->paid_at)
                                        · pagado el @localtime($payment->paid_at)
                                    @elseif ($payment->created_at)
                                        · @localtime($payment->created_at)
                                    @endif
                                </p>

                                @if (in_array($payment->id, $newPayments, true))
                                    <p class="mt-1 text-sm font-semibold text-green-800">● Pago nuevo</p>
                                @endif
                            </div>

                            <x-payment-phase :phase="$payment->phase()" />
                        </div>

                        @if ($payment->phase() === PaymentPhase::AmountMismatch)
                            <p class="mt-2 rounded-md border border-amber-700 bg-amber-50 p-3 text-sm text-amber-900">
                                @if ($payment->paid_centavos !== null)
                                    El cobro era de @money($payment->amount_centavos) y Pey reporta un pago de @money($payment->paid_centavos).
                                @else
                                    Pey reporta un pago, pero no pudimos comprobar que fuera de @money($payment->amount_centavos).
                                @endif
                                La cotización no avanzó. Revisa el depósito en tu cuenta y ponte de acuerdo con tu cliente.
                            </p>
                        @elseif ($payment->phase() === PaymentPhase::Paid && $quote->paidUnexpectedly($payment))
                            <p class="mt-2 rounded-md border border-amber-700 bg-amber-50 p-3 text-sm text-amber-900">
                                ⚠ Este pago llegó cuando esa parte ya estaba pagada o la cotización estaba cerrada.
                                Puede que tu cliente haya pagado dos veces: revísalo y, si es así, devuélvele el dinero.
                            </p>
                        @endif

                        @if ($payment->phase() === PaymentPhase::Unknown)
                            <p class="mt-2 text-sm text-amber-900">
                                Pey no respondió cuando se pidió este cobro, así que puede existir o no.
                                Mientras no se confirme, tu cliente no puede pedir otro.
                                Lo revisamos solos cada minuto: si nadie lo pagó, vence en unos 10 minutos.
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
