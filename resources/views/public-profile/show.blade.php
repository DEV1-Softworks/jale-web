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
</x-public-layout>
