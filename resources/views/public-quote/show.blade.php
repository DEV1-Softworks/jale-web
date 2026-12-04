<x-public-layout
    :title="$quote->title"
    :description="'Cotización de '.$worker->name.'.'"
    :noindex="true"
    :scripts="$panel->isOpen()"
>
    <header class="rounded-lg bg-white p-5 shadow-sm">
        <p class="text-sm text-gray-600">
            Cotización de
            <a href="{{ route('public-profile.show', $worker) }}" class="font-semibold text-gray-900 underline">{{ $worker->name }}</a>
            · {{ $worker->trade?->label() }}
        </p>

        <h1 class="mt-2 text-2xl font-semibold text-gray-900">{{ $quote->title }}</h1>

        <p class="mt-1 text-sm text-gray-700">Para {{ $quote->client_name }}</p>
    </header>

    @if (session('status') === 'quote-accepted')
        <p role="status" class="mt-4 rounded-md border border-green-700 bg-green-50 p-3 text-sm font-medium text-green-900">
            ✓ Listo, aceptaste la cotización.
        </p>
    @endif

    @if (session('error'))
        <p role="alert" class="mt-4 rounded-md border border-red-700 bg-red-50 p-3 text-sm font-medium text-red-900">
            ✕ {{ session('error') }}
        </p>
    @endif

    @if ($cancelled)
        <section class="mt-4 rounded-lg border border-red-700 bg-white p-5 shadow-sm" aria-labelledby="estado">
            <h2 id="estado" class="text-lg font-semibold text-gray-900">✕ Esta cotización fue cancelada</h2>

            <p class="mt-1 text-sm text-gray-700">
                Si todavía necesitas el trabajo, pídele una nueva a {{ $worker->name }}.
            </p>

            <a href="{{ route('public-profile.show', $worker) }}" class="mt-4 flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Pedir otra cotización
            </a>
        </section>
    @else
        @if ($expired)
            <section class="mt-4 rounded-lg border border-amber-700 bg-amber-50 p-5 text-amber-900" aria-labelledby="estado">
                <h2 id="estado" class="text-lg font-semibold">Esta cotización ya venció</h2>

                <p class="mt-1 text-sm">
                    Estuvo vigente hasta el @localdate($quote->valid_until). Pídele a {{ $worker->name }} que la actualice.
                </p>
            </section>
        @endif

        <section class="mt-4 rounded-lg bg-white p-5 shadow-sm" aria-labelledby="conceptos">
            <h2 id="conceptos" class="text-lg font-semibold text-gray-900">Lo que incluye</h2>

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

            @unless ($expired)
                <p class="mt-3 text-sm text-gray-600">Vigente hasta el @localdate($quote->valid_until).</p>
            @endunless

            @if ($quote->notes)
                <p class="mt-3 whitespace-pre-line break-words text-sm text-gray-800">{{ $quote->notes }}</p>
            @endif
        </section>

        @if ($quote->status->isAccepted())
            <section class="mt-4 rounded-lg border border-green-700 bg-white p-5 shadow-sm" aria-labelledby="estado">
                <h2 id="estado" class="text-lg font-semibold text-gray-900">✓ Cotización aceptada</h2>

                <p class="mt-1 text-sm text-gray-700">
                    La aceptó {{ $quote->accepted_name }} el @localtime($quote->accepted_at).
                    @if ($quote->maskedAcceptedPhone())
                        Teléfono para el cobro: {{ $quote->maskedAcceptedPhone() }}.
                    @endif
                </p>

                <p class="mt-3 text-sm font-medium text-gray-900">Estado: {{ $quote->status->label() }}</p>

                @if ($paidPayments->isNotEmpty())
                    <ul class="mt-3 space-y-1 border-t border-gray-200 pt-3 text-sm text-gray-800">
                        @foreach ($paidPayments as $payment)
                            <li class="flex items-start justify-between gap-3">
                                <span>
                                    ✓ {{ $payment->kind->label() }} pagado
                                    @if ($payment->paid_at)
                                        <span class="block text-xs text-gray-600">@localtime($payment->paid_at)</span>
                                    @endif
                                </span>
                                <span class="shrink-0 font-medium text-gray-900">@money($payment->amount_centavos)</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($quote->status === \App\Enums\QuoteStatus::DepositPaid)
                    <p class="mt-3 text-sm text-gray-700">
                        El saldo de @money($quote->balance_centavos) se paga al terminar el trabajo: {{ $worker->name }} te enviará el enlace.
                    </p>
                @endif
            </section>

            @if ($panel->kind)
                @include('public-quote.partials.payment')
            @endif

            {{-- The receipt has its own link, which can be passed on. --}}
            <a href="{{ $quote->receiptUrl() }}" class="mt-4 flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Ver recibo
            </a>
        @elseif ($quote->canBeAccepted())
            <section id="aceptar" class="mt-4 rounded-lg bg-white p-5 shadow-sm" aria-labelledby="aceptar-titulo">
                <h2 id="aceptar-titulo" class="text-lg font-semibold text-gray-900">Aceptar cotización</h2>

                <p class="mt-1 text-sm text-gray-600">
                    Al aceptar, {{ $worker->name }} sabrá que quieres el trabajo. Todavía no pagas nada:
                    el anticipo de @money($quote->deposit_centavos) se paga después, con CoDi.
                </p>

                <form method="POST" action="{{ route('public-quote.accept', $quote) }}" class="mt-4 space-y-4">
                    @csrf

                    <div>
                        <x-input-label for="name" value="Tu nombre" />
                        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $quote->client_name)" required maxlength="80" autocomplete="name" />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="phone" value="Tu teléfono (10 dígitos)" />
                        <x-text-input id="phone" name="phone" type="tel" inputmode="numeric" class="mt-1 block w-full" :value="old('phone')" required autocomplete="tel-national" aria-describedby="phone-help" />
                        <p id="phone-help" class="mt-1 text-xs text-gray-600">A este número te llegará el cobro de CoDi.</p>
                        <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                    </div>

                    <div>
                        <label for="privacy" class="flex min-h-[44px] items-start gap-3 text-sm text-gray-700">
                            <input id="privacy" name="privacy" type="checkbox" value="1" required autocomplete="off" @checked(old('privacy')) class="mt-0.5 h-5 w-5 rounded border-gray-300 text-gray-800 focus:ring-indigo-500">
                            <span>
                                Acepto el <a href="{{ route('privacy') }}" class="underline">aviso de privacidad</a>:
                                mi nombre y mi teléfono se comparten solo con {{ $worker->name }}, para enviarme el cobro.
                            </span>
                        </label>
                        <x-input-error :messages="$errors->get('privacy')" class="mt-2" />
                    </div>

                    <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                        Aceptar cotización
                    </button>
                </form>
            </section>
        @endif
    @endif
</x-public-layout>
