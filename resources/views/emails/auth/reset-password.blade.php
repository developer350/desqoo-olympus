@php
    $logoSrc = isset($message)
        ? $message->embed(public_path('images/desqoo-olympus-logo.png'))
        : asset('images/desqoo-olympus-logo.png');
    $recipientName = is_object($user) && !empty($user->name) ? $user->name : null;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Desqoo Olympus — Reset Password Notification</title>
</head>
<body style="margin: 0; padding: 0; background-color: #F8FAFC; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #0F172A; -webkit-font-smoothing: antialiased;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #F8FAFC; width: 100%;">
        <tr>
            <td align="center" style="padding: 32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px; width: 100%; background-color: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; overflow: hidden;">
                    <!-- Dark Brand Header -->
                    <tr>
                        <td style="background-color: #080D24; padding: 24px 32px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td valign="middle" style="padding-right: 12px;">
                                        <img src="{{ $logoSrc }}" width="44" height="44" alt="Desqoo Olympus Logo" style="display: block; border: 0; width: 44px; height: 44px;">
                                    </td>
                                    <td valign="middle">
                                        <div style="font-size: 20px; font-weight: 700; line-height: 1.1; color: #FFFFFF; letter-spacing: -0.02em;">
                                            Desqoo Olympus
                                        </div>
                                        <div style="margin-top: 4px; font-size: 10px; font-weight: 600; line-height: 1; color: #94A3B8; letter-spacing: 0.2em; text-transform: uppercase;">
                                            PRODUCTION MANAGEMENT
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Body Content -->
                    <tr>
                        <td style="padding: 32px;">
                            <h1 style="margin: 0 0 16px 0; font-size: 20px; font-weight: 700; line-height: 1.3; color: #0F172A;">
                                @if ($recipientName)
                                    Hello {{ $recipientName }},
                                @else
                                    Hello,
                                @endif
                            </h1>

                            <p style="margin: 0 0 16px 0; font-size: 15px; line-height: 1.6; color: #334155;">
                                You are receiving this email because we received a password reset request for your Desqoo Olympus account.
                            </p>

                            <p style="margin: 0 0 24px 0; font-size: 15px; line-height: 1.6; color: #334155;">
                                Click the button below to choose a new password for your account.
                            </p>

                            <!-- Primary CTA Button -->
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin: 0 0 24px 0;">
                                <tr>
                                    <td align="center" style="background-color: #080D24; border-radius: 8px;">
                                        <a href="{{ $resetUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 14px 28px; font-size: 15px; font-weight: 600; line-height: 1; color: #FFFFFF; text-decoration: none; border-radius: 8px;">
                                            Reset Password
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin: 0 0 16px 0; font-size: 14px; line-height: 1.6; color: #475569;">
                                This password reset link will expire in <strong>{{ $expireMinutes }} minutes</strong>.
                            </p>

                            <p style="margin: 0 0 20px 0; font-size: 14px; line-height: 1.6; color: #475569;">
                                If you did not request a password reset, no further action is required.
                            </p>

                            <p style="margin: 0 0 24px 0; font-size: 14px; line-height: 1.6; color: #334155;">
                                Regards,<br>
                                <strong style="color: #0F172A;">Desqoo Olympus Team</strong>
                            </p>

                            <!-- Fallback Plain-Text URL -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top: 1px solid #E2E8F0;">
                                <tr>
                                    <td style="padding-top: 20px;">
                                        <p style="margin: 0 0 8px 0; font-size: 12px; line-height: 1.5; color: #64748B;">
                                            If you're having trouble clicking the &ldquo;Reset Password&rdquo; button, copy and paste the URL below into your web browser:
                                        </p>
                                        <p style="margin: 0; font-size: 12px; line-height: 1.5; color: #0F172A; word-break: break-all;">
                                            <a href="{{ $resetUrl }}" target="_blank" rel="noopener noreferrer" style="color: #0284C7; text-decoration: underline;">{{ $resetUrl }}</a>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #F8FAFC; padding: 18px 32px; border-top: 1px solid #E2E8F0;">
                            <p style="margin: 0; font-size: 12px; line-height: 1.5; color: #64748B; text-align: center;">
                                &copy; {{ date('Y') }} Desqoo Olympus &middot; Production Management System
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
