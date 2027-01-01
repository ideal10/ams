<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Enums\IdType;
use App\Office\Enums\Parties\PersonType;
use App\Office\Enums\Treasury\IcaTax\TaxpayerRegime;
use App\Office\Enums\Treasury\IcaTax\TaxpayerStatus;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Parties\IdentificationNumber;
use App\Office\Services\Parties\PartyWriter;
use App\Office\Support\LocalDate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Registers a taxpayer in the ICA register (RIT): its party (written to
 * Financiero's terceros through `PartyWriter`), the taxpayer, its main
 * establishment and activities. Staff register at the Office; a Counter
 * registration request holds the same data until staff approve it.
 */
class TaxpayerRegistration
{
    /** The document types a taxpayer may have, as Financiero codes them (`IdType::dianCode()`). */
    public const array IDENTIFICATION_TYPES = [
        'nit' => 'NIT',
        'cc' => 'Cédula de ciudadanía',
        'ce' => 'Cédula de extranjería',
        'ti' => 'Tarjeta de identidad',
        'pp' => 'Pasaporte',
        'pep' => 'Permiso especial de permanencia',
        'die' => 'Documento de identificación extranjero',
        'foreign_nit' => 'NIT de otro país',
    ];

    public function __construct(private PartyWriter $parties) {}

    /**
     * The validation rules; the party's fields are required only when no
     * party has the number yet.
     *
     * @return array<string, mixed>
     */
    public static function rules(bool $isNewParty, bool $isLegal, bool $fromCounter = false): array
    {
        return [
            'identification_number' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-\s]+$/'],
            'party' => ['array'],
            'party.identification_type' => [Rule::requiredIf($isNewParty), 'nullable', Rule::in(array_keys(self::IDENTIFICATION_TYPES))],
            'party.person_type' => [Rule::requiredIf($isNewParty), 'nullable', Rule::enum(PersonType::class)],
            'party.business_name' => [Rule::requiredIf($isNewParty && $isLegal), 'nullable', 'string', 'max:200'],
            'party.first_name' => [Rule::requiredIf($isNewParty && ! $isLegal), 'nullable', 'string', 'max:50'],
            'party.middle_name' => ['nullable', 'string', 'max:50'],
            'party.first_surname' => [Rule::requiredIf($isNewParty && ! $isLegal), 'nullable', 'string', 'max:50'],
            'party.second_surname' => ['nullable', 'string', 'max:50'],
            'party.address' => [Rule::requiredIf($isNewParty), 'nullable', 'string', 'max:100'],
            'party.email' => [Rule::requiredIf($isNewParty), 'nullable', 'email', 'max:80'],
            'party.phone' => ['nullable', 'string', 'max:50'],
            'party.mobile_phone' => ['nullable', 'string', 'max:50'],
            'party.department_code' => [Rule::requiredIf($isNewParty), 'nullable', 'regex:/^\d{2}$/'],
            'party.municipality_code' => [Rule::requiredIf($isNewParty), 'nullable', 'regex:/^\d{3}$/'],
            'party.tax_regime' => [Rule::requiredIf($isNewParty), 'nullable', 'regex:/^\d{1,3}$/'],
            'registration_number' => ['nullable', 'string', 'max:50', Rule::unique('ica_tax_taxpayers', 'registration_number')],
            'commercial_name' => ['nullable', 'string', 'max:255'],
            'regime' => ['required', Rule::enum(TaxpayerRegime::class)],
            // A citizen cannot declare himself an agent: staff set these on approval.
            'is_withholding_agent' => [$fromCounter ? 'prohibited' : 'boolean'],
            'is_self_withholder' => [$fromCounter ? 'prohibited' : 'boolean'],
            'is_large_taxpayer' => [$fromCounter ? 'prohibited' : 'boolean'],
            'registered_on' => ['required', 'date', 'before_or_equal:'.LocalDate::today()],
            'establishment.name' => ['required', 'string', 'max:255'],
            'establishment.address' => ['nullable', 'string', 'max:255'],
            'establishment.has_signs' => ['boolean'],
            'activities' => ['required', 'array', 'min:1', 'max:20'],
            'activities.*' => ['integer', Rule::exists('ica_tax_economic_activities', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'identification_number' => 'identificación',
            'party.identification_type' => 'tipo de documento',
            'party.person_type' => 'tipo de persona',
            'party.business_name' => 'razón social',
            'party.first_name' => 'primer nombre',
            'party.first_surname' => 'primer apellido',
            'party.address' => 'dirección',
            'party.email' => 'correo electrónico',
            'party.department_code' => 'departamento (código DANE)',
            'party.municipality_code' => 'municipio (código DANE)',
            'party.tax_regime' => 'régimen tributario',
            'registration_number' => 'número de matrícula',
            'regime' => 'régimen',
            'registered_on' => 'fecha de inscripción',
            'establishment.name' => 'nombre del establecimiento',
            'activities' => 'actividades',
        ];
    }

    public static function existingParty(string $identification): ?Party
    {
        $number = IdentificationNumber::normalize($identification);

        return $number === '' ? null : Party::query()->where('identification_number', $number)->first();
    }

    public static function isRegistered(string $identification): bool
    {
        $party = self::existingParty($identification);

        return $party !== null && Taxpayer::query()->where('party_id', $party->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data  validated by `rules()`
     *
     * @throws IcaTaxRefused when the party is already registered
     */
    public function register(array $data, ?string $userDocument = null): Taxpayer
    {
        IcaFilingService::assertAvailable();

        $number = IdentificationNumber::normalize((string) $data['identification_number'], IdType::tryFrom((string) ($data['party']['identification_type'] ?? '')));
        $party = self::existingParty($number);

        if ($party !== null && Taxpayer::query()->where('party_id', $party->id)->exists()) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.already_registered', ['identification' => $number]);
        }

        $typed = array_filter(Arr::only($data['party'] ?? [], Party::SHARED), fn (mixed $value): bool => filled($value));

        $party = $typed === [] && $party !== null
            ? $this->parties->ensureInFinanciero($party, $userDocument)
            : $this->parties->save([...$typed, 'identification_number' => $number, 'is_taxpayer' => true], $party, $userDocument);

        return DB::transaction(function () use ($data, $party): Taxpayer {
            $taxpayer = Taxpayer::create([
                'party_id' => $party->id,
                'registration_number' => $data['registration_number'] ?? null,
                'commercial_name' => $data['commercial_name'] ?? null,
                'regime' => $data['regime'],
                'status' => TaxpayerStatus::ACTIVE,
                'is_withholding_agent' => $data['is_withholding_agent'] ?? false,
                'is_self_withholder' => $data['is_self_withholder'] ?? false,
                'is_large_taxpayer' => $data['is_large_taxpayer'] ?? false,
                'registered_on' => $data['registered_on'],
            ]);
            $establishment = $taxpayer->establishments()->create([
                'name' => $data['establishment']['name'],
                'address' => $data['establishment']['address'] ?? null,
                'has_signs' => $data['establishment']['has_signs'] ?? false,
                'is_main' => true,
                'opened_on' => $data['registered_on'],
            ]);

            foreach (array_values(array_unique($data['activities'])) as $index => $activityId) {
                $establishment->activities()->create(['economic_activity_id' => $activityId, 'is_primary' => $index === 0, 'valid_from' => $data['registered_on']]);
            }

            return $taxpayer;
        });
    }
}
