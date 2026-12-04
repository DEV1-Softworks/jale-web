<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Solicitudes</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-2xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            @forelse ($leads as $lead)
                <x-lead-card :lead="$lead" linked />
            @empty
                <div class="rounded-lg bg-white p-5 text-sm text-gray-600 shadow-sm">
                    Todavía nadie te ha pedido una cotización. Comparte tu página pública desde tu inicio.
                </div>
            @endforelse

            {{ $leads->links() }}
        </div>
    </div>
</x-app-layout>
