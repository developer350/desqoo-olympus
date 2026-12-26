<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\UserSessionManager;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view with a strict Referrer-Policy header.
     */
    public function create(Request $request, string $token): Response
    {
        $email = $request->query('email', '');

        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => is_string($email) ? $email : '',
        ])->toResponse($request)->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(ResetPasswordRequest $request, UserSessionManager $sessionManager): RedirectResponse
    {
        $status = Password::reset(
            [...$request->only('email', 'password', 'password_confirmation', 'token'), 'is_active' => true],
            function (User $user, string $password) use ($sessionManager): void {
                $user->forceFill([
                    'password' => $password,
                ])->save();

                $sessionManager->invalidateFor($user);

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->to(route('login', absolute: false))->with('status', __($status));
        }

        throw ValidationException::withMessages([
            'email' => [__('This password reset link is invalid or has expired.')],
        ]);
    }
}
