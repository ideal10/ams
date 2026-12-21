<?php

namespace App\Office\Calculators\Treasury\IcaTax;

/**
 * What concept rate filters look at besides the declared amounts.
 */
final readonly class TaxpayerProfile
{
    public function __construct(
        public string $regime,
        public string $personType,
        public int $establishments = 1,
        public bool $hasSigns = false,
        public string $identificationNumber = '',
    ) {}

    /**
     * @return array{regime: string, person_type: string, establishments: int, has_signs: bool, identification_number: string}
     */
    public function toArray(): array
    {
        return [
            'regime' => $this->regime,
            'person_type' => $this->personType,
            'establishments' => $this->establishments,
            'has_signs' => $this->hasSigns,
            'identification_number' => $this->identificationNumber,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['regime'],
            (string) $data['person_type'],
            (int) ($data['establishments'] ?? 1),
            (bool) ($data['has_signs'] ?? false),
            (string) ($data['identification_number'] ?? ''),
        );
    }
}
