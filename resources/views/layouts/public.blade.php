<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name', 'Jale') }}</title>
        @if ($description)
            <meta name="description" content="{{ $description }}">
        @endif

        @if ($noindex)
            <meta name="robots" content="noindex, nofollow">
        @endif

        <x-head-icons />

        {{-- Styles only: the pages a client opens need no JavaScript, except
             a quote while a charge is waiting, for its countdown. --}}
        @vite($scripts ? ['resources/css/app.css', 'resources/js/public.js'] : ['resources/css/app.css'])
    </head>
    <body class="font-sans text-gray-900 antialiased bg-gray-100">
        <x-fake-mode-notice />

        <div class="mx-auto flex min-h-screen w-full max-w-md flex-col px-4 py-6">
            <main class="flex-1">
                {{ $slot }}
            </main>

            <footer class="mt-8 text-center text-xs text-gray-600">
                <p>
                    Hecho con <a href="{{ url('/') }}" class="font-semibold underline">Jale</a>
                    ·
                    <a href="{{ route('privacy') }}" class="underline">Aviso de privacidad</a>
                </p>
            </footer>
        </div>
    </body>
</html>
