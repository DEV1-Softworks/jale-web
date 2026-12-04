@props(['code', 'title'])

{{-- An error page in Spanish on the public layout: styles from the built
     stylesheet only, so the Content Security Policy does not block it. --}}
<x-public-layout :title="$title" :noindex="true">
    <section class="rounded-lg bg-white p-5 shadow-sm">
        <p class="text-sm font-semibold text-gray-600">Error {{ $code }}</p>

        <h1 class="mt-1 text-2xl font-semibold text-gray-900">{{ $title }}</h1>

        <p class="mt-2 text-gray-700">{{ $slot }}</p>

        <a href="{{ url('/') }}" class="mt-5 flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
            Ir al inicio
        </a>
    </section>
</x-public-layout>
