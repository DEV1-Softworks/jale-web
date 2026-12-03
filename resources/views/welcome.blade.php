<x-guest-layout>
    <div class="text-center">
        <h1 class="text-2xl font-semibold text-gray-900">Jale</h1>

        <p class="mt-2 text-gray-700">
            Cotiza desde tu celular, envía el enlace por WhatsApp y cobra con CoDi.
        </p>

        <p class="mt-2 text-sm text-gray-600">
            Para mecánicos, carpinteros, plomeros, electricistas y quien trabaje por su cuenta.
            El dinero llega directo a tu cuenta: Jale nunca lo recibe.
        </p>
    </div>

    <div class="mt-6 flex flex-col gap-3">
        @auth
            <a href="{{ route('dashboard') }}" class="inline-flex justify-center rounded-md bg-gray-800 px-4 py-3 text-sm font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Ir a mi inicio
            </a>
        @else
            <a href="{{ route('register') }}" class="inline-flex justify-center rounded-md bg-gray-800 px-4 py-3 text-sm font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Crear mi cuenta
            </a>

            <a href="{{ route('login') }}" class="inline-flex justify-center rounded-md border border-gray-300 bg-white px-4 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Ya tengo cuenta
            </a>
        @endauth
    </div>

    <p class="mt-6 text-center text-xs text-gray-500">
        Jale es un proyecto independiente. No es un producto oficial de Pey ni de Banco de México.
    </p>
</x-guest-layout>
