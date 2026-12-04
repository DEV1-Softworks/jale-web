{{--
    The service worker stores this page and shows it when a page cannot be
    fetched. It is requested without cookies and shown to anybody, so it must
    never say anything about the person looking at it.
--}}
<x-public-layout title="Sin conexión" :noindex="true">
    <div class="mt-10 rounded-lg bg-white p-6 text-center shadow-sm">
        <x-application-logo class="mx-auto h-14 w-14 text-gray-800" />

        <h1 class="mt-4 text-xl font-semibold text-gray-900">Sin conexión</h1>

        <p class="mt-2 text-gray-700">
            No pudimos cargar la página. Revisa tu internet y vuelve a intentar.
        </p>

        {{-- An empty address loads again the page that could not be fetched. --}}
        <a href="" class="mt-6 flex min-h-[44px] w-full items-center justify-center rounded-md bg-gray-800 px-4 py-3 text-base font-semibold text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
            Reintentar
        </a>
    </div>
</x-public-layout>
