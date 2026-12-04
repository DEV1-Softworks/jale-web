@php
    use App\Enums\PaymentKind;
    use App\Enums\PaymentMethod;
    use App\Enums\PaymentPhase;

    $lastPhase = $panel->last?->phase();
@endphp

{{-- What the client pays now. While a charge is open the section asks the
     server every few seconds whether anything changed (resources/js/payment-status.js). --}}
<section
    id="pago"
    class="mt-4 rounded-lg bg-white p-5 shadow-sm"
    aria-labelledby="pago-titulo"
    @if ($panel->isOpen())
        x-data="paymentStatus"
        data-url="{{ route('public-quote.payment-status', $quote) }}"
        data-state="{{ $quote->stateFingerprint() }}"
    @endif
>
    <h2 id="pago-titulo" class="text-lg font-semibold text-gray-900">
        {{ $panel->kind === PaymentKind::Deposit ? 'Paga el anticipo' : 'Paga el saldo' }}
    </h2>

    <p class="mt-1 text-2xl font-semibold text-gray-900">@money($panel->amountCentavos)</p>

    <p class="mt-1 text-sm text-gray-600">
        Con CoDi, desde la app de tu banco. El dinero llega directo a la cuenta de {{ $worker->name }}.
    </p>

    @if (session('payment-error'))
        <p role="alert" class="mt-4 rounded-md border border-red-700 bg-red-50 p-3 text-sm font-medium text-red-900">
            ✕ {{ session('payment-error') }}
        </p>
    @endif

    <x-input-error :messages="$errors->get('method')" class="mt-2" />

    @if ($panel->needsWorker)
        <p role="status" class="mt-4 rounded-md border border-amber-700 bg-amber-50 p-3 text-sm text-amber-900">
            ⚠ Hay un pago de esta cotización por revisar. Escríbele a {{ $worker->name }} antes de pagar otra vez.
        </p>
    @elseif ($panel->unsettled?->phase() === PaymentPhase::Sending)
        <p role="status" class="mt-4 rounded-md border border-blue-700 bg-blue-50 p-3 text-sm text-blue-900">
            ⏳ Estamos creando tu cobro. Esta página se actualiza sola.
        </p>
    @elseif ($panel->unsettled)
        <p role="status" class="mt-4 rounded-md border border-amber-700 bg-amber-50 p-3 text-sm text-amber-900">
            ⚠ No pudimos confirmar si tu cobro se creó. Si te llega un cobro de CoDi por @money($panel->amountCentavos), puedes pagarlo.
            Si no llega, espera unos minutos: todavía no se puede pedir otro.
        </p>
    @else
        @foreach ($panel->waiting as $payment)
            <div class="mt-4 rounded-md border border-gray-300 p-4">
                <h3 class="font-semibold text-gray-900">{{ $payment->method->label() }}</h3>

                @if ($payment->method === PaymentMethod::Push)
                    <p class="mt-1 text-sm text-gray-700">
                        Enviamos el cobro al celular {{ $quote->maskedAcceptedPhone() }}.
                        Abre la app de tu banco y autoriza el pago.
                    </p>
                @elseif ($payment->method === PaymentMethod::Qr)
                    <img
                        src="{{ $payment->qrImage() }}"
                        width="{{ \App\Support\QrImage::SIZE }}"
                        height="{{ \App\Support\QrImage::SIZE }}"
                        alt="Código QR de CoDi para pagar @money($payment->amount_centavos)"
                        class="mx-auto mt-3 h-60 w-60"
                    >
                    <p class="mt-3 text-sm text-gray-700">
                        Escanéalo con la app de tu banco, en la opción de CoDi.
                    </p>
                @elseif ($payment->linkUrl())
                    <p class="mt-1 text-sm text-gray-700">
                        Se abre la página de pago de Pey, el servicio con el que cobra {{ $worker->name }}.
                    </p>
                    <a href="{{ $payment->linkUrl() }}" rel="noopener noreferrer" class="mt-3 flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                        Abrir la página de pago
                    </a>
                @endif

                <p class="mt-3 text-sm text-gray-700" x-data="countdown" data-seconds="{{ $payment->secondsLeft() }}">
                    Tiempo para pagar:
                    <span class="font-semibold tabular-nums text-gray-900" x-text="label">{{ $payment->timeLeft() }}</span>
                </p>
            </div>
        @endforeach

        @if ($panel->waiting !== [])
            <p class="mt-4 text-sm font-medium text-gray-900">
                Paga una sola vez. Esta página se actualiza sola.
            </p>

            <noscript>
                <p class="mt-2 text-sm text-gray-700">Actualiza la página para ver cómo va tu cobro.</p>
            </noscript>

            @if ($panel->canAsk() && $canCharge)
                <div class="mt-4 border-t border-gray-200 pt-4">
                    <p class="text-sm text-gray-700">¿No puedes pagar así? Prueba de otra forma:</p>

                    @foreach ($panel->offered as $method)
                        <form method="POST" action="{{ route('public-quote.payments.store', $quote) }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="method" value="{{ $method->value }}">

                            <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                                {{ $method->label() }}
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        @else
            @if ($lastPhase === PaymentPhase::Failed)
                <p role="alert" class="mt-4 rounded-md border border-red-700 bg-red-50 p-3 text-sm text-red-900">
                    ✕ {{ $panel->last?->failure?->messageForClient() }}
                </p>
            @elseif ($lastPhase === PaymentPhase::Lapsed || $lastPhase === PaymentPhase::Expired)
                <p role="status" class="mt-4 rounded-md border border-amber-700 bg-amber-50 p-3 text-sm text-amber-900">
                    ⚠ El cobro anterior venció sin pagarse. Pide otro cuando estés listo.
                </p>
            @endif

            @unless ($canCharge)
                <p role="status" class="mt-4 rounded-md border border-amber-700 bg-amber-50 p-3 text-sm text-amber-900">
                    ⚠ {{ $worker->name }} todavía no puede recibir pagos con CoDi aquí. Avísale.
                </p>
            @else
                <form method="POST" action="{{ route('public-quote.payments.store', $quote) }}" class="mt-4">
                    @csrf

                    <fieldset>
                        <legend class="text-sm font-medium text-gray-900">¿Cómo quieres pagar?</legend>

                        @foreach (PaymentMethod::cases() as $method)
                            <label for="method-{{ $method->value }}" class="mt-2 flex min-h-[44px] items-start gap-3 rounded-md border border-gray-300 p-3">
                                <input
                                    id="method-{{ $method->value }}"
                                    name="method"
                                    type="radio"
                                    value="{{ $method->value }}"
                                    autocomplete="off"
                                    @checked(old('method', $panel->preselected()?->value) === $method->value)
                                    class="mt-0.5 h-5 w-5 border-gray-300 text-gray-800 focus:ring-indigo-500"
                                >
                                <span>
                                    <span class="block font-medium text-gray-900">{{ $method->label() }}</span>
                                    <span class="block text-sm text-gray-600">
                                        @if ($method === PaymentMethod::Push)
                                            Te llega al {{ $quote->maskedAcceptedPhone() }} y lo autorizas en la app de tu banco.
                                        @elseif ($method === PaymentMethod::Qr)
                                            Lo escaneas con la app de tu banco. Sirve si ves esta página en otra pantalla.
                                        @else
                                            Abre una página de pago. También acepta tarjeta.
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>

                    <button type="submit" class="mt-4 flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                        Pagar @money($panel->amountCentavos)
                    </button>
                </form>
            @endunless
        @endif
    @endif
</section>
