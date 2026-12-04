<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Cobros con CoDi</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-2xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            @if (session('status') === 'pey-connected')
                <p role="status" class="rounded-md border border-green-700 bg-green-50 p-3 text-sm font-medium text-green-900">
                    ✓ Tu cuenta de Pey quedó conectada.
                </p>
            @elseif (session('status') === 'pey-verified')
                <p role="status" class="rounded-md border border-green-700 bg-green-50 p-3 text-sm font-medium text-green-900">
                    ✓ Pey respondió bien con tu llave.
                </p>
            @elseif (session('status') === 'pey-rejected')
                <p role="alert" class="rounded-md border border-red-700 bg-red-50 p-3 text-sm font-medium text-red-900">
                    ✕ Pey ya no acepta tu llave. Conecta tu cuenta otra vez con una llave nueva.
                </p>
            @endif

            @if (session('error'))
                <p role="alert" class="rounded-md border border-red-700 bg-red-50 p-3 text-sm font-medium text-red-900">
                    ✕ {{ session('error') }}
                </p>
            @endif

            <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="estado">
                @if ($connection === null)
                    <h3 id="estado" class="text-lg font-semibold text-gray-900">Todavía no conectas tu cuenta de Pey</h3>

                    <p class="mt-1 text-sm text-gray-600">
                        Para cobrar con CoDi necesitas tu propia cuenta de Pey. Lo que pagan tus clientes llega directo a tu cuenta: Jale nunca recibe tu dinero ni te cobra comisión.
                    </p>
                @else
                    <h3 id="estado" class="text-lg font-semibold text-gray-900">Tu cuenta de Pey</h3>

                    @if ($connection->isUsable())
                        <p class="mt-2 inline-flex items-center rounded-full border border-green-700 bg-green-50 px-3 py-1 text-sm font-semibold text-green-900">
                            {{ $connection->status->label() }} ✓
                        </p>
                    @else
                        <p class="mt-2 inline-flex items-center rounded-full border border-red-700 bg-red-50 px-3 py-1 text-sm font-semibold text-red-900">
                            ✕ {{ $connection->status->label() }}
                        </p>

                        <p class="mt-2 text-sm text-gray-700">
                            No puedes cobrar hasta que conectes tu cuenta otra vez con una llave nueva.
                        </p>
                    @endif

                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-gray-600">Llave de Pey</dt>
                            <dd class="font-medium text-gray-900">termina en {{ $connection->key_last4 }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-gray-600">CLABE donde recibes</dt>
                            <dd class="font-medium text-gray-900">termina en {{ $connection->clabe_last4 }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-gray-600">Última comprobación</dt>
                            <dd class="font-medium text-gray-900">@localtime($connection->verified_at)</dd>
                        </div>
                    </dl>

                    <p class="mt-3 text-xs text-gray-600">
                        Por seguridad no volvemos a mostrar tu llave, tu clave de avisos ni tu CLABE completa.
                    </p>

                    <form method="POST" action="{{ route('pey-connection.verify') }}" class="mt-4">
                        @csrf

                        <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-base font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                            Probar la conexión
                        </button>
                    </form>
                @endif
            </section>

            <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="avisos">
                <h3 id="avisos" class="text-lg font-semibold text-gray-900">1. Tu dirección de avisos</h3>

                <p class="mt-1 text-sm text-gray-600">
                    Cópiala y pégala en el portal de Pey, donde se configuran los webhooks. Con ella Pey nos avisa cuando te pagan. Al guardarla, Pey te da una clave que empieza con <span class="font-mono">whsec_</span>.
                </p>

                <div class="mt-4">
                    <x-input-label for="webhook_url" value="Dirección de avisos (URL del webhook)" />
                    <x-text-input id="webhook_url" type="url" class="mt-1 block w-full bg-gray-50 text-sm" :value="$webhookUrl" autocomplete="off" readonly />
                </div>
            </section>

            <section class="rounded-lg bg-white p-5 shadow-sm" aria-labelledby="conectar">
                <h3 id="conectar" class="text-lg font-semibold text-gray-900">
                    2. {{ $connection === null ? 'Conecta tu cuenta' : 'Cambia tus datos de Pey' }}
                </h3>

                <p class="mt-1 text-sm text-gray-600">
                    @if ($connection === null)
                        Antes de guardar comprobamos tu llave con Pey. La guardamos cifrada y nadie puede volver a verla.
                    @else
                        Escribe los tres datos otra vez: reemplazan a los que tenías. Si Pey no acepta la llave nueva, tu conexión se queda como está.
                    @endif
                </p>

                <form method="POST" action="{{ route('pey-connection.store') }}" class="mt-4 space-y-5">
                    @csrf

                    <div>
                        <x-input-label for="api_key" value="Llave de Pey (API key)" />
                        <x-text-input id="api_key" name="api_key" type="password" class="mt-1 block w-full" autocomplete="off" autocapitalize="none" spellcheck="false" required />
                        <x-input-error :messages="$errors->get('api_key')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="webhook_secret" value="Clave de avisos (empieza con whsec_)" />
                        <x-text-input id="webhook_secret" name="webhook_secret" type="password" class="mt-1 block w-full" autocomplete="off" autocapitalize="none" spellcheck="false" required />
                        <x-input-error :messages="$errors->get('webhook_secret')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="clabe" value="CLABE de la cuenta donde recibes tus cobros" />
                        <x-text-input id="clabe" name="clabe" type="text" inputmode="numeric" class="mt-1 block w-full" autocomplete="off" maxlength="24" aria-describedby="clabe-help" required />
                        <p id="clabe-help" class="mt-1 text-xs text-gray-600">Son 18 dígitos. La guardamos cifrada y solo mostramos los últimos 4.</p>
                        <x-input-error :messages="$errors->get('clabe')" class="mt-2" />
                    </div>

                    <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                        {{ $connection === null ? 'Conectar mi cuenta de Pey' : 'Guardar mis datos de Pey' }}
                    </button>
                </form>

                <p class="mt-4 text-xs text-gray-600">
                    Jale es un proyecto independiente: no es un producto de Pey ni de Banco de México.
                    <a href="{{ route('privacy') }}" class="underline">Aviso de privacidad</a>
                </p>
            </section>
        </div>
    </div>
</x-app-layout>
