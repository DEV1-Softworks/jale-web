<x-guest-layout>
    <h1 class="text-xl font-semibold text-gray-900">Arma tu página</h1>

    <p class="mt-1 text-sm text-gray-600">
        Con estos datos creamos la página que compartes con tus clientes para que te pidan cotizaciones.
    </p>

    <form method="POST" action="{{ route('onboarding.store') }}" class="mt-6 space-y-5">
        @csrf

        @include('profile.partials.worker-fields')

        <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
            Crear mi página
        </button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf

        <button type="submit" class="min-h-[44px] text-sm text-gray-600 underline hover:text-gray-900">
            {{ __('Log Out') }}
        </button>
    </form>
</x-guest-layout>
