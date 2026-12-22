<?php

namespace App\Notifications;

use App\Mail\ResetPasswordMail;
use App\Models\IdentityAccount;
use Illuminate\Auth\Notifications\ResetPassword;

/**
 * The link to create or change a central IDEAL.10 password, sent by the
 * `identity_accounts` broker as the branded ResetPasswordMail. It opens the
 * issuer's reset page (`identity.password.reset`).
 */
class IdentityResetPassword extends ResetPassword
{
    /**
     * @param  IdentityAccount  $notifiable
     */
    public function toMail($notifiable): ResetPasswordMail
    {
        return (new ResetPasswordMail(
            $notifiable,
            route('identity.password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]),
            (int) config('auth.passwords.identity_accounts.expire'),
            'Cree o cambie su contraseña IDEAL.10',
            'identity-reset-password',
        ))->to($notifiable->email)->locale(config('app.locale'));
    }
}
