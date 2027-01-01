<?php

namespace App\Mail;

use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Services\Identity\IssuerSettings;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * What came of someone's request for access to an entity's Financiero:
 * approved, or refused for the reason the operator wrote. It never says
 * which user it is.
 */
class FinancieroAccessMail extends BrandedMail
{
    public function __construct(public IdentityAccount $account, public Entity $entity, public ?string $reason = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->reason === null
            ? __('Ya puede entrar al Financiero de :entity', ['entity' => $this->entity->name])
            : __('Su solicitud para el Financiero de :entity', ['entity' => $this->entity->name]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.financiero-access',
            text: 'mail.financiero-access-text',
            with: [
                ...$this->brandData(),
                'url' => IssuerSettings::url(),
                'intro' => $this->reason === null
                    ? __('Ya puede entrar al Financiero de :entity con su cuenta IDEAL.10 (:email).', ['entity' => $this->entity->name, 'email' => $this->account->email])
                    : __('No aprobamos su solicitud de acceso al Financiero de :entity.', ['entity' => $this->entity->name]),
            ],
        );
    }
}
