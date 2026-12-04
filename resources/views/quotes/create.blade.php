<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Nueva cotización</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('quotes.store') }}" class="space-y-6 rounded-lg bg-white p-5 shadow-sm">
                @csrf
                <input type="hidden" name="form_token" value="{{ old('form_token', $formToken) }}">

                @include('quotes.partials.form')

                <button type="submit" class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                    Guardar cotización
                </button>
            </form>
        </div>
    </div>
</x-app-layout>
