@props(['installable' => false])

{{--
    The icons and the colour of the browser bar, for every layout. Only the
    pages a worker uses link the manifest: a client has nothing to install.
--}}
<meta name="theme-color" content="#1f2937">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="icon" href="{{ asset('icons/icon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
@if ($installable)
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
@endif
