<?php

use App\Controllers\Api\AuthApiController;
use App\Controllers\HomeController;
use App\Middleware\Api;
use App\Middleware\ApiAuth;
use Sphp\Core\Router;

$api = new Router();

$api->group(['prefix' => '/api', 'middleware' => [Api::class]], function (Router $r) {
    $r->get('/welcome', HomeController::class, 'welcome');
    $r->get('/health', HomeController::class, 'health');
    $r->post('/login', AuthApiController::class, 'login');

    $r->group(['middleware' => [ApiAuth::class]], function (Router $auth) {
        $auth->get('/me', AuthApiController::class, 'me');
        $auth->post('/logout', AuthApiController::class, 'logout');
    });
});

$api->dispatch();
