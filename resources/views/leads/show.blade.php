<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Solicitud de {{ $lead->name }}</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-2xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <x-lead-card :lead="$lead" />

            <a href="{{ route('leads.index') }}" class="inline-flex min-h-[44px] items-center text-sm text-gray-700 underline">
                ← Todas las solicitudes
            </a>
        </div>
    </div>
</x-app-layout>
