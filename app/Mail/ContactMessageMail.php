<?php

namespace App\Mail;

use App\Models\AdminUser;
use App\Site\Models\ContactMessage;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A new message from the Site's contact form, to an Admin user who may read
 * it (ContactMessage::recipients()). Queued by the contact form. "Reply" in
 * the mail client answers the visitor directly.
 */
class ContactMessageMail extends BrandedMail
{
    use SerializesModels;

    public function __construct(public ContactMessage $contactMessage, public AdminUser $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Nuevo mensaje de contacto: :entidad', ['entidad' => $this->contactMessage->organization]),
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->fullName())],
        );
    }

    public function content(): Content
    {
        $policy = $this->contactMessage->privacyPolicyVersion;

        return new Content(
            view: 'mail.contact-message',
            text: 'mail.contact-message-text',
            with: [
                ...$this->brandData(),
                'panelUrl' => route('admin.contact-messages.show', $this->contactMessage),
                'fields' => [
                    __('Nombre') => $this->contactMessage->fullName(),
                    __('Entidad') => $this->contactMessage->organization,
                    __('Teléfono') => $this->contactMessage->phone,
                    __('Correo') => $this->contactMessage->email,
                    __('Datos personales') => $policy
                        ? __('Autorizó su tratamiento (política v:number)', ['number' => $policy->number])
                        : __('Sin autorización registrada'),
                ],
            ],
        );
    }
}
