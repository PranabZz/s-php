<?php

namespace App\Controllers\Dashboard;

use App\Models\Users;
use Sphp\Auth\Auth;
use Sphp\Core\ApiController;
use Sphp\Core\Request;
use Sphp\Core\View;
use Utopia\Auth\Hashes\Bcrypt;
use Utopia\Auth\Proofs\Password;

class ProfileController extends ApiController
{
    public function index()
    {
        $user = Auth::user();
        View::render('dashboard.php', [
            'user' => $user,
            'section' => 'settings',
        ]);
    }

    public function updateProfile()
    {
        $request = Request::request();
        if (!validateCsrfToken((string) ($request['csrf_token'] ?? ''))) {
            return redirect('/settings', ['error' => 'Invalid session token. Please try again.']);
        }

        $user = Auth::user();
        if (!$user) {
            return redirect('/login', ['error' => 'Please sign in first.']);
        }

        $name = trim((string) ($request['name'] ?? ''));
        $email = trim((string) ($request['email'] ?? ''));

        if ($name === '' || $email === '') {
            return redirect('/settings', ['error' => 'Name and email are required.']);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect('/settings', ['error' => 'Please enter a valid email address.']);
        }

        $existing = Users::findByEmail($email);
        if ($existing && (int) $existing['id'] !== (int) $user['id']) {
            return redirect('/settings', ['error' => 'That email address is already in use.']);
        }

        Users::update([
            'name' => $name,
            'email' => $email,
        ], $user['id']);

        $fresh = Users::findByID($user['id']);
        if ($fresh) {
            $_SESSION['user'] = $fresh;
        }

        return redirect('/settings', ['success' => 'Profile updated successfully.']);
    }

    public function updatePassword()
    {
        $request = Request::request();
        if (!validateCsrfToken((string) ($request['csrf_token'] ?? ''))) {
            return redirect('/settings', ['error' => 'Invalid session token. Please try again.']);
        }

        $user = Auth::user();
        if (!$user) {
            return redirect('/login', ['error' => 'Please sign in first.']);
        }

        $current = (string) ($request['current_password'] ?? '');
        $new = (string) ($request['new_password'] ?? '');
        $confirm = (string) ($request['confirm_password'] ?? '');

        if ($current === '' || $new === '' || $confirm === '') {
            return redirect('/settings', ['error' => 'All password fields are required.']);
        }

        if (strlen($new) < 6) {
            return redirect('/settings', ['error' => 'New password must be at least 6 characters.']);
        }

        if ($new !== $confirm) {
            return redirect('/settings', ['error' => 'New password and confirmation do not match.']);
        }

        $verifier = new Password([Password::BCRYPT => new Bcrypt()]);
        if (!$verifier->verify($current, (string) ($user['password'] ?? ''))) {
            return redirect('/settings', ['error' => 'Current password is incorrect.']);
        }

        $hasher = new Bcrypt();
        Users::update([
            'password' => $hasher->hash($new),
        ], $user['id']);

        $fresh = Users::findByID($user['id']);
        if ($fresh) {
            $_SESSION['user'] = $fresh;
        }

        return redirect('/settings', ['success' => 'Password updated successfully.']);
    }

    public function deleteAccount()
    {
        $request = Request::request();
        if (!validateCsrfToken((string) ($request['csrf_token'] ?? ''))) {
            return redirect('/settings', ['error' => 'Invalid session token. Please try again.']);
        }

        $user = Auth::user();
        if (!$user) {
            return redirect('/login', ['error' => 'Please sign in first.']);
        }

        $password = (string) ($request['password'] ?? '');
        $verifier = new Password([Password::BCRYPT => new Bcrypt()]);
        if (!$verifier->verify($password, (string) ($user['password'] ?? ''))) {
            return redirect('/settings', ['error' => 'Password is incorrect. Account was not deleted.']);
        }

        Users::delete($user['id']);
        Auth::logout();

        return redirect('/login', ['success' => 'Your account has been deleted.']);
    }
}
