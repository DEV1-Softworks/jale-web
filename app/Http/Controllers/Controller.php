<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * The signed-in worker. Routes that call it sit behind the `auth`
     * middleware; without a session it answers like that middleware does.
     *
     * @throws AuthenticationException
     */
    protected function currentUser(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new AuthenticationException;
    }
}
