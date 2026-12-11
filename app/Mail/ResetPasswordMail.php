<?php

namespace App\Mail;

use App\Models\AdminUser;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "¿Olvidaste tu contraseña?" in the Admin: the link to choose a new one,
 * with the Site's look. Laravel's ResetPassword notification still sends it
 * (App\Notifications\AdminResetPassword), so the token and its expiry work
 * as before.
 */
class ResetPasswordMail extends BrandedMail
{
    public function __construct(public AdminUser $user, public string $url, public int $expiresInMinutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Restablece tu contraseña de IDEAL.10'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.reset-password',
            text: 'mail.reset-password-text',
            with: $this->brandData(),
        );
    }
}
