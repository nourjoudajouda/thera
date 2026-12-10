<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class DoctorResetPassword extends ResetPassword
{
    protected function buildMailMessage(#[\SensitiveParameter] $url): MailMessage
    {
        return (new MailMessage)
            ->subject('إعادة تعيين كلمة المرور | ثييرا')
            ->view(['mail.doctor-reset-password', 'mail.doctor-reset-password-text'], [
                'resetUrl' => $url,
                'expiresInMinutes' => config('auth.passwords.doctors.expire'),
            ]);
    }
}
