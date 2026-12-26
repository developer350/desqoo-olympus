<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserSessionManager
{
    public function invalidateFor(User $user, bool $clearResetTokens = false): void
    {
        $originalTimestamps = $user->timestamps;
        $user->timestamps = false;
        $user->forceFill([
            'remember_token' => Str::random(60),
            'session_version' => ($user->session_version ?? 1) + 1,
        ])->save();
        $user->timestamps = $originalTimestamps;

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }

        if ($clearResetTokens) {
            DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))
                ->where('email', $user->email)
                ->delete();
        }
    }
}
