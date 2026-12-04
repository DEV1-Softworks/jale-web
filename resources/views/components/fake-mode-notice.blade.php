{{-- Fake mode (PEY_MODE=fake): nobody should take a made-up payment, or a
     receipt of one, for a real one. --}}
@if (\App\Enums\PeyMode::current()->isFake())
    <p role="status" data-fake-mode class="border-b border-amber-700 bg-amber-100 px-4 py-2 text-center text-sm font-medium text-amber-950">
        ⚠ Modo de prueba: los cobros no son reales y no se mueve dinero.
    </p>
@endif
