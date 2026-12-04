<?php

namespace App\Controllers\Authentication;

use App\Controllers\Authentication\VerificationController;
use App\Jobs\SendVerificationMail;
use App\Jobs\SendWelcomeMail;
use App\Models\Users;
use Sphp\Core\ApiController;
use Sphp\Core\Request;
use Sphp\Core\View;
use Sphp\Auth\Auth;

/**
 * RegisterController Controller
 */
class RegisterController extends ApiController
{
    public function index()
    {
        View::render('register.php');
    }

    public function register()
    {
        $request = Request::request();

        $email = $request['email'] ?? null;
        $password = $request['password'] ?? null;

        if (!$email || !$password) {
            return redirect('register', ['error' => 'All fields are required']);
        }

        Users::save($request);
        $user = Users::findByEmail($email);

        if ($user) {
            dispatch(new SendWelcomeMail($user['email'], $user['name'] ?? ''));
            $verifyUrl = VerificationController::buildSignedUrl((int) $user['id'], (string) $user['email']);
            dispatch(new SendVerificationMail((string) $user['email'], $verifyUrl, (string) ($user['name'] ?? '')));
            Auth::login($user);
            return redirect('dashboard', ['success' => 'User registered successfully']);
        } else {
            return redirect('register', ['error' => 'Failed to register user']);
        }

    }
}
