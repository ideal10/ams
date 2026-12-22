<?php

namespace App\Mail;

use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "¿Olvidaste tu contraseña?": the link to choose a new password, with the
 * Site's look, for any account that can reset its password. Laravel's
 * ResetPassword notification still sends it (App\Notifications\AdminResetPassword,
 * App\Notifications\IdentityResetPassword), so the token and its expiry work
 * as before.
 *
 * The Admin gets the defaults. Other accounts name their own subject and
 * views (`mail.{template}` and `mail.{template}-text`); the subject is
 * translated when the mail is built, so it follows the mail's locale.
 */
class ResetPasswordMail extends BrandedMail
{
    public function __construct(
        public CanResetPassword $user,
        public string $url,
        public int $expiresInMinutes,
        public string $subjectLine = 'Restablece tu contraseña de IDEAL.10',
        public string $template = 'reset-password',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->subjectLine));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.'.$this->template,
            text: 'mail.'.$this->template.'-text',
            with: $this->brandData(),
        );
    }
}
