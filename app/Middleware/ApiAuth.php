<?php

namespace App\Middleware;

use Sphp\Auth\PersonalAccessToken;
use Sphp\Core\Request;
use Sphp\Core\Response;

class ApiAuth
{
    public function handle(): mixed
    {
        $bearer = Request::bearerToken();
        if (!$bearer) {
            Response::response(401, 'Missing Bearer token', 'error');
            return null;
        }

        $verified = (new PersonalAccessToken())->verify($bearer);
        if (!$verified) {
            Response::response(401, 'Invalid or expired Bearer token', 'error');
            return null;
        }

        app()->instance('api_user', $verified['user']);
        app()->instance('api_token', $verified['token']);
        return true;
    }
}
