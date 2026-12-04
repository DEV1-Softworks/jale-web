<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

// The pages are used on phones: a control shorter than 44 px is hard to hit.
// Heights were measured in Chrome at 360 px; this keeps the shared components
// from losing the class that gives them that height.
it('gives the shared controls a touch target of 44 px', function (string $component): void {
    expect(Blade::render($component))->toContain('min-h-[44px]');
})->with([
    '<x-text-input name="example" />',
    '<x-primary-button>Guardar</x-primary-button>',
    '<x-secondary-button>Cancelar</x-secondary-button>',
    '<x-danger-button>Borrar</x-danger-button>',
]);

it('gives every field of the quote editor a touch target of 44 px', function (): void {
    $html = $this->actingAs(plumber())->get('/quotes/create')->assertOk()->getContent();

    preg_match_all('/<(?:input|select)\b[^>]*>/', $html, $fields);

    $short = array_filter(
        $fields[0],
        fn (string $field): bool => ! str_contains($field, 'type="hidden"') && ! str_contains($field, 'min-h-[44px]'),
    );

    expect($fields[0])->not->toBeEmpty()
        ->and(array_values($short))->toBe([]);
});
