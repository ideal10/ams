<?php

namespace App\Mail;

use App\Models\AdminUser;
use App\PolicyPublishCode;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The code that confirms publishing a data policy version, or withdrawing
 * the one in force, to the Admin user doing it (PolicyPublishCode). Sent
 * right away with Mail::send, not queued: they are waiting for it, and the
 * code never sits in the jobs table.
 */
class PrivacyPolicyCodeMail extends BrandedMail
{
    /**
     * @param  string  $action  PolicyPublishCode::PUBLISH (version $number) or ::WITHDRAW (the one in force).
     */
    public function __construct(public AdminUser $user, public string $code, public int $number, public string $action = PolicyPublishCode::PUBLISH) {}

    public function envelope(): Envelope
    {
        // The code stays out of the subject and preheader: those show on a
        // locked phone's notifications.
        return new Envelope(subject: $this->action === PolicyPublishCode::WITHDRAW
            ? __('Tu código para retirar la política de datos')
            : __('Tu código para publicar la política de datos'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.privacy-policy-code',
            text: 'mail.privacy-policy-code-text',
            with: [
                ...$this->brandData(),
                'minutes' => PolicyPublishCode::MINUTES,
                'withdraw' => $this->action === PolicyPublishCode::WITHDRAW,
            ],
        );
    }
}
