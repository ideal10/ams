<?php

namespace App\Mail;

use App\Models\AdminUser;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The sign-in details of an Admin account another admin just created (or
 * whose password they reset): username, temporary password and a link to the
 * panel. Sent right away with Mail::send, not queued, so the admin learns at
 * once whether it went out and the password never sits in the jobs table.
 */
class TemporaryPasswordMail extends BrandedMail
{
    /**
     * @param  bool  $reset  An existing account got a new temporary password.
     */
    public function __construct(public AdminUser $user, public string $password, public bool $reset = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->reset
            ? __('Tu nueva clave temporal de IDEAL.10')
            : __('Tu acceso al panel de IDEAL.10'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.temporary-password',
            text: 'mail.temporary-password-text',
            with: [
                ...$this->brandData(),
                'loginUrl' => route('admin.login'),
                'intro' => $this->reset
                    ? __('Se generó una nueva clave temporal para tu cuenta en el panel de IDEAL.10. Estos son tus datos para entrar:')
                    : __('Te crearon una cuenta en el panel de IDEAL.10. Estos son tus datos para entrar:'),
            ],
        );
    }
}
