<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\BridgeMessage;

/**
 * A third party created or updated in Financiero's `terceros`, by its
 * document. Whoever saves it waits for the answer and is told when it was not
 * saved, so it has no row in the log: one sent again later would bring back a
 * change staff were told was lost.
 */
final readonly class TercerosSave extends BridgeMessage
{
    public const string TYPE = 'terceros_save';

    public const string ENDPOINT = '/terceros-save';

    public const array OUTCOMES = ['recorded'];

    public const ?string CAPABILITY = 'terceros';

    /**
     * @param  string|null  $documentType  the DIAN code (`IdType::dianCode()`)
     * @param  string|null  $expectedFingerprint  the one AMS last copied: Financiero refuses to write over a later change
     */
    public function __construct(
        public ?string $documentType = null,
        public ?string $personType = null,
        public ?string $identificationNumber = null,
        public ?string $firstName = null,
        public ?string $middleName = null,
        public ?string $firstSurname = null,
        public ?string $secondSurname = null,
        public ?string $businessName = null,
        public ?string $address = null,
        public ?string $phone = null,
        public ?string $mobilePhone = null,
        public ?string $email = null,
        public ?string $website = null,
        public ?string $departmentCode = null,
        public ?string $municipalityCode = null,
        public ?string $taxRegime = null,
        public ?bool $isTaxpayer = null,
        public ?string $expectedFingerprint = null,
        public ?string $userDocument = null,
    ) {}

    /**
     * Without what is empty: Financiero keeps what AMS leaves out.
     */
    public function body(): array
    {
        return array_filter(parent::body(), fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
