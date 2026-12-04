<?php

use App\Controllers\Authentication\LoginController;
use App\Controllers\Authentication\PasswordResetController;
use App\Controllers\Authentication\RegisterController;
use App\Controllers\Authentication\VerificationController;
use App\Controllers\Dashboard\DashboardController;
use App\Controllers\Dashboard\ProfileController;
use App\Controllers\HomeController;
use App\Middleware\AuthenticatedUser;
use App\Middleware\GuestMiddleware;
use Sphp\Core\Router;

$router = new Router();

// ======================
// Public & Guest Routes
// ======================
$router->get('/', HomeController::class, 'index');
$router->get('/verify-email', VerificationController::class, 'verify');

$router->group(['middleware' => [GuestMiddleware::class]], function (Router $r) {
    $r->get('/login', LoginController::class, 'index');
    $r->post('/login', LoginController::class, 'login');
    $r->get('/register', RegisterController::class, 'index');
    $r->post('/register', RegisterController::class, 'register');
    $r->get('/forgot-password', PasswordResetController::class, 'showForgotForm');
    $r->post('/forgot-password', PasswordResetController::class, 'sendResetLink');
    $r->get('/reset-password', PasswordResetController::class, 'showResetForm');
    $r->post('/reset-password', PasswordResetController::class, 'resetPassword');
});

$router->post('/logout', LoginController::class, 'logout');

// ======================
// Protected Routes
// ======================
$router->group(['middleware' => [AuthenticatedUser::class]], function (Router $r) {
    $r->get('/dashboard', DashboardController::class, 'index');
    $r->get('/settings', ProfileController::class, 'index');
    $r->post('/settings/profile', ProfileController::class, 'updateProfile');
    $r->post('/settings/password', ProfileController::class, 'updatePassword');
    $r->post('/settings/delete', ProfileController::class, 'deleteAccount');
    $r->post('/verify-email/resend', VerificationController::class, 'resend');
});

$router->dispatch();
