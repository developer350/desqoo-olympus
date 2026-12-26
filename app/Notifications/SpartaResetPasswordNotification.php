<?php

namespace App\Notifications;

use App\Mail\ResetPasswordMail;
use Illuminate\Auth\Notifications\ResetPassword;

class SpartaResetPasswordNotification extends ResetPassword
{
    /**
     * Build the mail representation of the notification.
     */
    public function toMail($notifiable): ResetPasswordMail
    {
        $expireMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
        $recipient = $notifiable->routeNotificationFor('mail', $this) ?? $notifiable->getEmailForPasswordReset();

        return (new ResetPasswordMail(
            $notifiable,
            $this->resetUrl($notifiable),
            $expireMinutes,
        ))->to($recipient);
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
