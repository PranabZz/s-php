<?php

namespace App\Middleware;

use Sphp\Auth\Auth;

class GuestMiddleware
{
    public function handle(): mixed
    {
        if (Auth::check()) {
            redirect('/dashboard', ['info' => 'You are already logged in.']);
            return null;
        }

        return true;
    }
}
