<x-public-layout
    :title="$worker->name.' · '.$worker->trade?->label()"
    :description="'Pide una cotización a '.$worker->name.' ('.$worker->trade?->label().', '.$worker->zone.').'"
>
    <header class="rounded-lg bg-white p-5 shadow-sm">
        <h1 class="text-2xl font-semibold text-gray-900">{{ $worker->name }}</h1>

        <p class="mt-1 text-gray-700">
            {{ $worker->trade?->label() }} · {{ $worker->zone }}
        </p>

        @if ($worker->bio)
            <p class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $worker->bio }}</p>
        @endif
    </header>

    <section id="pedir-cotizacion" class="mt-4 rounded-lg bg-white p-5 shadow-sm" aria-labelledby="pedir-cotizacion-titulo">
        <h2 id="pedir-cotizacion-titulo" class="text-lg font-semibold text-gray-900">Pedir cotización</h2>

        @if (session('error'))
            <p role="alert" class="mt-3 rounded-md border border-red-700 bg-red-50 p-3 text-sm font-medium text-red-900">
                ✕ {{ session('error') }}
            </p>
        @endif

        @if (session('status') === 'lead-sent')
            <p role="status" class="mt-3 rounded-md border border-green-700 bg-green-50 p-3 text-sm font-medium text-green-900">
                ✓ Listo. {{ $worker->name }} recibió tu solicitud y te contactará pronto.
            </p>
        @else
            <p class="mt-1 text-sm text-gray-600">
                Cuéntale qué necesitas. Te contactará por teléfono o WhatsApp.
            </p>
        @endif

        <form method="POST" action="{{ route('public-profile.leads.store', $worker) }}" class="mt-4 space-y-4">
            @csrf

            <div>
                <x-input-label for="name" value="Tu nombre" />
                <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name')" required maxlength="80" autocomplete="name" />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="phone" value="Tu teléfono (10 dígitos)" />
                <x-text-input id="phone" name="phone" type="tel" inputmode="numeric" class="mt-1 block w-full" :value="old('phone')" required autocomplete="tel-national" />
                <x-input-error :messages="$errors->get('phone')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="message" value="¿Qué necesitas?" />
                <textarea id="message" name="message" rows="4" required maxlength="1000" autocomplete="off" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('message') }}</textarea>
                <x-input-error :messages="$errors->get('message')" class="mt-2" />
            </div>

            <div>
                <label for="privacy" class="flex min-h-[44px] items-start gap-3 text-sm text-gray-700">
                    <input id="privacy" name="privacy" type="checkbox" value="1" required autocomplete="off" @checked(old('privacy')) class="mt-0.5 h-5 w-5 rounded border-gray-300 text-gray-800 focus:ring-indigo-500">
                    <span>
                        Acepto el <a href="{{ route('privacy') }}" class="underline">aviso de privacidad</a>:
                        mi nombre y mi teléfono se comparten solo con {{ $worker->name }}.
                    </span>
                </label>
                <x-input-error :messages="$errors->get('privacy')" class="mt-2" />
            </div>

            <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Pedir cotización
            </button>
        </form>
    </section>
</x-public-layout>
