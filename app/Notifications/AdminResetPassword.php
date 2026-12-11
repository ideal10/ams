<?php

namespace App\Notifications;

use App\Mail\ResetPasswordMail;
use App\Models\AdminUser;
use Illuminate\Auth\Notifications\ResetPassword;

/**
 * Laravel's password reset notification for Admin users, sent as the
 * branded ResetPasswordMail in the account's language. Office and Counter
 * users keep Laravel's default mail.
 */
class AdminResetPassword extends ResetPassword
{
    /**
     * @param  AdminUser  $notifiable
     */
    public function toMail($notifiable): ResetPasswordMail
    {
        $broker = 'admin_users';

        return (new ResetPasswordMail(
            $notifiable,
            route('admin.password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]),
            (int) config("auth.passwords.{$broker}.expire"),
        ))->to($notifiable->email)->locale($notifiable->locale ?? config('app.locale'));
    }
}
