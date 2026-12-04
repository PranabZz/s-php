<?php

namespace App\Controllers\Api;

use App\Models\Users;
use Sphp\Auth\PersonalAccessToken;
use Sphp\Core\ApiController;
use Sphp\Core\Request;
use Utopia\Auth\Hashes\Bcrypt;
use Utopia\Auth\Proofs\Password;

class AuthApiController extends ApiController
{
    public function login(): void
    {
        $validation = Request::validate([
            'email' => 'required|email',
            'password' => 'required',
        ], $this->db);

        if (!$validation['valid']) {
            $this->jsonResponse(['success' => false, 'errors' => $validation['errors']], 422);
        }

        $email = trim((string) $validation['data']['email']);
        $password = (string) $validation['data']['password'];

        $user = Users::findByEmail($email);
        $verifier = new Password([Password::BCRYPT => new Bcrypt()]);
        if (!$user || !$verifier->verify($password, (string) ($user['password'] ?? ''))) {
            $this->errorResponse('Invalid credentials', 401);
        }

        $tokenName = trim((string) Request::input('device_name', 'api')) ?: 'api';
        $issued = (new PersonalAccessToken($this->db))->create((int) $user['id'], $tokenName);
        unset($user['password']);

        $this->successResponse('Authenticated', [
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at'],
            'user' => $user,
        ]);
    }

    public function me(): void
    {
        $user = app()->has('api_user') ? app('api_user') : $this->authenticate();
        $this->successResponse('Authenticated user', ['user' => $user]);
    }

    public function logout(): void
    {
        $token = app()->has('api_token') ? app('api_token') : null;
        if ($token && isset($token['id'])) {
            (new PersonalAccessToken($this->db))->revoke((int) $token['id']);
        }
        $this->successResponse('Token revoked');
    }
}
