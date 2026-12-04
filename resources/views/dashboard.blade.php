<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-7xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            @if (session('status') === 'onboarding-completed')
                <p role="status" class="rounded-md border border-green-700 bg-green-50 p-3 text-sm font-medium text-green-900">
                    ✓ Tu página está lista. Compártela con tus clientes.
                </p>
            @endif

            @unless ($user->hasVerifiedEmail())
                <div class="rounded-md border border-amber-700 bg-amber-50 p-4 text-sm text-amber-900">
                    <p class="font-semibold">Falta verificar tu correo</p>
                    <p class="mt-1">
                        Te enviamos un enlace a {{ $user->email }}. Hasta que lo abras no podemos avisarte por correo cuando te pidan una cotización.
                    </p>

                    <form method="POST" action="{{ route('verification.send') }}" class="mt-2">
                        @csrf

                        <button type="submit" class="min-h-[44px] font-semibold underline">
                            {{ __('Resend Verification Email') }}
                        </button>
                    </form>

                    @if (session('status') === 'verification-link-sent')
                        <p role="status" class="mt-1 font-medium">✓ {{ __('A new verification link has been sent to your email address.') }}</p>
                    @endif
                </div>
            @endunless

            @unless ($canCharge)
                <div class="rounded-md border border-amber-700 bg-amber-50 p-4 text-sm text-amber-900">
                    <p class="font-semibold">{{ $peyRejected ? 'Pey ya no acepta tu llave' : 'Falta conectar tu cuenta de Pey' }}</p>
                    <p class="mt-1">
                        Tus clientes pueden ver tus cotizaciones, pero no pagarte con CoDi hasta que la conectes.
                    </p>

                    <a href="{{ route('pey-connection.show') }}" class="mt-3 flex min-h-[44px] w-full items-center justify-center rounded-md border border-amber-800 bg-white px-4 py-3 text-base font-semibold text-amber-900 hover:bg-amber-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 sm:w-auto sm:inline-flex">
                        Conectar mi cuenta de Pey
                    </a>
                </div>
            @endunless

            @if ($newPayments > 0)
                <div role="status" class="rounded-md border border-green-700 bg-green-50 p-4 text-sm text-green-900">
                    <p class="font-semibold">
                        ✓ {{ $newPayments === 1 ? 'Tienes 1 pago nuevo' : 'Tienes '.$newPayments.' pagos nuevos' }}
                    </p>

                    <a href="{{ route('quotes.index') }}" class="mt-3 flex min-h-[44px] w-full items-center justify-center rounded-md border border-green-800 bg-white px-4 py-3 text-base font-semibold text-green-900 hover:bg-green-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 sm:w-auto sm:inline-flex">
                        Ver mis cotizaciones
                    </a>
                </div>
            @endif

            <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="cotizaciones">
                <h3 id="cotizaciones" class="text-lg font-semibold text-gray-900">Cotizaciones</h3>

                <p class="mt-1 text-sm text-gray-600">
                    @if ($quoteCount === 0)
                        Arma tu primera cotización y envíala por WhatsApp.
                    @elseif ($quoteCount === 1)
                        Tienes 1 cotización.
                    @else
                        Tienes {{ $quoteCount }} cotizaciones.
                    @endif
                </p>

                <div class="mt-4 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('quotes.create') }}" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 sm:w-auto">
                        Nueva cotización
                    </a>

                    @if ($quoteCount > 0)
                        <a href="{{ route('quotes.index') }}" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 sm:w-auto">
                            Ver cotizaciones
                        </a>
                    @endif
                </div>
            </section>

            {{-- Shown only when the browser offers to install the app. --}}
            <section x-data="installPrompt" x-show="available" x-cloak class="rounded-lg border border-indigo-700 bg-indigo-50 p-5" aria-labelledby="instalar">
                <h3 id="instalar" class="text-lg font-semibold text-gray-900">Instala Jale en tu celular</h3>

                <p class="mt-1 text-sm text-gray-700">
                    Ábrela desde tu pantalla de inicio, como cualquier otra app. Casi no ocupa espacio.
                </p>

                <div class="mt-4 flex flex-col gap-3 sm:flex-row">
                    <button type="button" x-on:click="install()" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 sm:w-auto">
                        Instalar
                    </button>

                    <button type="button" x-on:click="dismiss()" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 sm:w-auto">
                        Ahora no
                    </button>
                </div>
            </section>

            <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="pagina-publica">
                <h3 id="pagina-publica" class="text-lg font-semibold text-gray-900">Tu página pública</h3>

                <p class="mt-1 text-sm text-gray-600">
                    Compártela para que tus clientes te pidan cotizaciones.
                </p>

                <p class="mt-3 break-all text-sm">
                    <a href="{{ $profileUrl }}" class="font-medium text-indigo-700 underline">{{ $profileUrl }}</a>
                </p>

                <a href="{{ $shareUrl }}" rel="noopener noreferrer" class="mt-4 flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 sm:w-auto sm:inline-flex">
                    Compartir por WhatsApp
                </a>
            </section>

            <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="solicitudes">
                <h3 id="solicitudes" class="text-lg font-semibold text-gray-900">Solicitudes</h3>

                <p class="mt-1 text-sm text-gray-600">
                    @if ($leadCount === 0)
                        Todavía nadie te ha pedido una cotización.
                    @elseif ($leadCount === 1)
                        Tienes 1 solicitud.
                    @else
                        Tienes {{ $leadCount }} solicitudes.
                    @endif
                </p>

                @if ($leadCount > 0)
                    <a href="{{ route('leads.index') }}" class="mt-4 flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 sm:w-auto sm:inline-flex">
                        Ver solicitudes
                    </a>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
