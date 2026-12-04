<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\View\View;

/**
 * A worker's public page at /t/{slug}. No account needed to see it; an
 * unknown slug is a 404 from the route binding.
 */
final class PublicProfileController extends Controller
{
    public function show(User $worker): View
    {
        return view('public-profile.show', ['worker' => $worker]);
    }
}
