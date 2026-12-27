<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\UserError;
use App\Core\Validator;

final class AuthController extends Controller
{
    public function home(Request $request): Response
    {
        return $this->app->auth->user() !== null ? Response::redirect('/dashboard') : $this->app->render('auth/home', 'Sign in');
    }

    public function login(Request $request): Response
    {
        try {
            $this->app->auth->login($request->text('email'), $request->secret('password'), $request->ip);
        } catch (UserError $e) {
            $this->app->log('login_failed', $request->text('email'), $request->ip);

            return $this->app->render('auth/home', 'Sign in', [
                'errors' => ['email' => $e->getMessage()], 'old' => ['email' => $request->text('email')],
            ], 422);
        }
        $this->app->log('login', '', $request->ip);

        return Response::redirect('/dashboard');
    }

    public function logout(Request $request): Response
    {
        $this->app->auth->logout();

        return Response::redirect('/');
    }

    public function forgot(Request $request): Response
    {
        return $this->app->render('auth/forgot', 'Reset your password');
    }

    public function sendReset(Request $request): Response
    {
        $v = new Validator($request);
        $email = $v->email();
        if (!$v->ok()) {
            return $this->app->render('auth/forgot', 'Reset your password', ['errors' => $v->errors, 'old' => $request->body], 422);
        }
        $this->app->auth->requestReset($email);

        return $this->done('/', 'If that email has an account, a reset link is on its way. It works for one hour.');
    }

    public function confirm(Request $request): Response
    {
        return $this->app->render('auth/confirm', 'Confirm your email address', ['token' => $request->queryText('token')]);
    }

    /** A button rather than the link itself, because some mail programs open every link to check it. */
    public function saveConfirm(Request $request): Response
    {
        if (!$this->app->auth->confirmEmail($request->text('token'))) {
            throw new UserError('That link has expired or was already used. Try signing in. If your email still needs confirming, we will send a new link.');
        }

        return $this->done('/', 'Email address confirmed. You can sign in now.');
    }

    public function reset(Request $request): Response
    {
        return $this->resetPage($request->queryText('token'), []);
    }

    public function saveReset(Request $request): Response
    {
        $token = $request->text('token');
        $userId = $this->app->auth->userForToken($token);
        $v = new Validator($request);
        $password = $v->newPassword();
        if ($userId === null || !$v->ok()) {
            return $this->resetPage($token, $v->errors);
        }
        $this->app->auth->setPassword($userId, $password);

        return $this->done('/', 'Password saved. Sign in with it now.');
    }

    /** @param array<string, string> $errors */
    private function resetPage(string $token, array $errors): Response
    {
        $valid = $this->app->auth->userForToken($token) !== null;

        return $this->app->render('auth/reset', 'Choose a new password', ['token' => $token, 'valid' => $valid, 'errors' => $errors], $errors === [] && $valid ? 200 : 422);
    }
}
