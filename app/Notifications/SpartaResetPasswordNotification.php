<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class SpartaResetPasswordNotification extends ResetPassword
{
    /**
     * Build the mail representation of the notification.
     */
    protected function buildMailMessage($url): MailMessage
    {
        $expireMinutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject(__('Desqoo Olympus — Reset Password Notification'))
            ->greeting(__('Desqoo Olympus – Production Management System'))
            ->line(__('You are receiving this email because we received a password reset request for your Desqoo Olympus account.'))
            ->action(__('Reset Password'), $url)
            ->line(__('This password reset link will expire in :count minutes.', ['count' => $expireMinutes]))
            ->line(__('If you did not request a password reset, no further action is required.'));
    }

    /**
     * Generate the reset URL using APP_URL to prevent Host-header poisoning.
     */
    protected function resetUrl($notifiable): string
    {
        if (static::$createUrlCallback) {
            return call_user_func(static::$createUrlCallback, $notifiable, $this->token);
        }

        $baseUrl = rtrim((string) config('app.url'), '/');
        $relativePath = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false);

        return $baseUrl.$relativePath;
    }
}
