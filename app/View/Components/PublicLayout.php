<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * The layout of the pages a client opens from a link: no worker navigation
 * and, unless a page asks for it with `scripts`, no JavaScript.
 */
final class PublicLayout extends Component
{
    public function __construct(
        public readonly ?string $title = null,
        public readonly ?string $description = null,
        public readonly bool $noindex = false,
        public readonly bool $scripts = false,
    ) {}

    public function render(): View
    {
        return view('layouts.public');
    }
}
