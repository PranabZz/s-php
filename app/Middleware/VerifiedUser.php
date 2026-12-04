<?php

namespace App\Middleware;

use Sphp\Auth\Auth;
use Sphp\Core\ErrorHandler;
use Sphp\Core\Response;

class VerifiedUser
{
    public function handle(): mixed
    {
        $user = Auth::user();
        if (!$user) {
            if (ErrorHandler::isJsonRequest()) {
                Response::response(401, 'Unauthenticated', 'error');
                return null;
            }
            redirect('/login', ['error' => 'Please sign in first.']);
            return null;
        }

        if (empty($user['verified'])) {
            if (ErrorHandler::isJsonRequest()) {
                Response::response(403, 'Email address is not verified', 'error');
                return null;
            }
            redirect('/settings', ['error' => 'Please verify your email address first.']);
            return null;
        }

        return true;
    }
}
