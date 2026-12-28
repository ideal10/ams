<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Counter\Models\CounterUser;
use App\Enums\IdType;
use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FiledVia;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\PortalRole;
use App\Office\Enums\Treasury\IcaTax\RegistrationRequestStatus;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Treasury\IcaTax\AccessCode;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\DeclarationLine;
use App\Office\Models\Treasury\IcaTax\RegistrationRequest;
use App\Office\Models\Treasury\IcaTax\Representation;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Parties\IdentificationNumber;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * ICA on the Counter (plan, section 7.3). A Counter user acts for a taxpayer
 * only through an active representation, proven by an access code staff
 * gave the taxpayer or by staff approving his registration request; the
 * identification number on his Counter profile proves nothing. He files by
 * signing with his password, which is recorded with the hash of what he
 * signed.
 */
class IcaPortal
{
    /** Letters and digits that cannot be mistaken for each other on paper. */
    private const string CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private IcaFilingService $filings,
        private TaxpayerRegistration $registration,
    ) {}

    /**
     * A new access code for the taxpayer, shown once to staff. Earlier
     * unused codes stop working.
     */
    public function issueAccessCode(Taxpayer $taxpayer, ?string $userId, int $validDays = 30): string
    {
        $code = '';

        for ($index = 0; $index < 10; $index++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        DB::transaction(function () use ($taxpayer, $userId, $validDays, $code): void {
            $taxpayer->accessCodes()->whereNull('used_at')->update(['expires_at' => now()]);
            $taxpayer->accessCodes()->create([
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addDays($validDays),
                'created_by' => $userId,
            ]);
        });

        return substr($code, 0, 5).'-'.substr($code, 5);
    }

    /**
     * Links the Counter user to the taxpayer with this identification when
     * the code is its current one. Every failure answers the same, so the
     * form tells nothing about which taxpayers exist.
     *
     * @throws IcaTaxRefused
     */
    public function redeem(CounterUser $user, string $identification, string $code, PortalRole $role): Representation
    {
        IcaFilingService::assertAvailable();

        $number = IdentificationNumber::normalize($identification);
        $typed = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        $invalid = new IcaTaxRefused('exceptions.office.ica_tax.access_code_invalid');

        $taxpayer = $number === '' ? null : Taxpayer::query()->whereHas('party', fn ($query) => $query->where('identification_number', $number))->first();
        $accessCode = $taxpayer?->accessCodes()->whereNull('used_at')->where('expires_at', '>', now())->latest('id')->first();

        if ($accessCode === null || ! $accessCode->isUsable()) {
            throw $invalid;
        }

        // Counted outside any transaction, so a wrong code is never rolled back.
        if (! Hash::check($typed, $accessCode->code_hash)) {
            $accessCode->increment('failed_attempts');

            throw $invalid;
        }

        return DB::transaction(function () use ($user, $taxpayer, $accessCode, $role, $invalid): Representation {
            $spent = AccessCode::query()->whereKey($accessCode->id)->whereNull('used_at')->lockForUpdate()->update(['used_at' => now(), 'used_by' => $user->id]);

            if ($spent === 0) {
                throw $invalid;
            }

            $representation = Representation::query()->firstOrNew(['counter_user_id' => $user->id, 'taxpayer_id' => $taxpayer->id]);
            $representation->fill([
                'role' => $role,
                'verified_by_method' => 'access_code',
                'approved_by' => $accessCode->created_by,
                'approved_at' => now(),
                'revoked_at' => null,
                'revoked_by' => null,
            ])->save();

            return $representation;
        });
    }

    /**
     * Starts a draft on the Counter for a taxpayer the user represents.
     *
     * @throws IcaTaxRefused
     */
    public function draft(CounterUser $user, Taxpayer $taxpayer, FormType $formType, int $fiscalYear, ?int $period, ActivityType $activityType, DeclarationInput $input, int $installments = 1): Declaration
    {
        if ($this->representation($user, $taxpayer) === null) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.not_represented');
        }

        return DB::transaction(function () use ($user, $taxpayer, $formType, $fiscalYear, $period, $activityType, $input, $installments): Declaration {
            $declaration = $this->filings->draft($taxpayer, $formType, $fiscalYear, $period, $activityType, $input, $installments);
            $declaration->update(['filed_via' => FiledVia::COUNTER, 'counter_user_id' => $user->id]);

            return $declaration;
        });
    }

    /**
     * The user's active representation of the taxpayer, or null.
     */
    public function representation(CounterUser $user, Taxpayer|string $taxpayer): ?Representation
    {
        return Representation::query()->active()
            ->where('counter_user_id', $user->id)
            ->where('taxpayer_id', $taxpayer instanceof Taxpayer ? $taxpayer->id : $taxpayer)
            ->first();
    }

    /**
     * Whether the user may see the declaration: a filed (or superseded or
     * voided) one of a taxpayer he represents, or a draft started on the
     * Counter. Drafts staff are typing at the Office stay hidden.
     */
    public function canSee(CounterUser $user, Declaration $declaration): bool
    {
        if ($this->representation($user, $declaration->taxpayer_id) === null) {
            return false;
        }

        return ! $declaration->status->isEditable() || $declaration->filed_via === FiledVia::COUNTER;
    }

    /**
     * @param  array<string, mixed>  $data  validated by `TaxpayerRegistration::rules(..., fromCounter: true)`
     *
     * @throws IcaTaxRefused
     */
    public function requestRegistration(CounterUser $user, array $data, PortalRole $role): RegistrationRequest
    {
        IcaFilingService::assertAvailable();

        $number = IdentificationNumber::normalize((string) $data['identification_number'], IdType::tryFrom((string) ($data['party']['identification_type'] ?? '')));

        if (TaxpayerRegistration::isRegistered($number)) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.already_registered', ['identification' => $number]);
        }

        $pending = RegistrationRequest::query()
            ->where('counter_user_id', $user->id)
            ->where('identification', $number)
            ->where('status', RegistrationRequestStatus::PENDING)
            ->exists();

        if ($pending) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.request_pending');
        }

        // A citizen describes only a party AMS does not know yet: what staff
        // approve must never overwrite an existing party's data.
        $existing = TaxpayerRegistration::existingParty($number);

        if ($existing !== null) {
            $data['party'] = [];
        }

        $party = $data['party'] ?? [];
        $name = trim((string) ($party['business_name'] ?? '')) ?: trim(implode(' ', array_filter([$party['first_name'] ?? null, $party['first_surname'] ?? null])));

        return RegistrationRequest::create([
            'counter_user_id' => $user->id,
            'identification' => $number,
            'name' => $existing->name ?? ($name !== '' ? $name : $number),
            'payload' => [...$data, 'role' => $role->value],
            'status' => RegistrationRequestStatus::PENDING,
        ]);
    }

    /**
     * Registers the taxpayer as requested, with the agent flags staff set,
     * and makes the requester its representative.
     *
     * @param  array{is_withholding_agent?: bool, is_self_withholder?: bool, is_large_taxpayer?: bool}  $flags
     *
     * @throws IcaTaxRefused
     */
    public function approve(RegistrationRequest $request, string $userId, ?string $userDocument, array $flags = []): Taxpayer
    {
        return DB::transaction(function () use ($request, $userId, $userDocument, $flags): Taxpayer {
            $request = RegistrationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($request->status !== RegistrationRequestStatus::PENDING) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.request_reviewed');
            }

            $data = collect($request->payload)->except('role')->all();
            $taxpayer = $this->registration->register([...$data, ...array_map('boolval', $flags)], $userDocument);

            Representation::create([
                'counter_user_id' => $request->counter_user_id,
                'taxpayer_id' => $taxpayer->id,
                'role' => $request->role(),
                'verified_by_method' => 'registration',
                'approved_by' => $userId,
                'approved_at' => now(),
            ]);

            $request->update([
                'status' => RegistrationRequestStatus::APPROVED,
                'taxpayer_id' => $taxpayer->id,
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
            ]);

            return $taxpayer;
        });
    }

    /**
     * @throws IcaTaxRefused
     */
    public function reject(RegistrationRequest $request, string $userId, string $note): RegistrationRequest
    {
        return DB::transaction(function () use ($request, $userId, $note): RegistrationRequest {
            $request = RegistrationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($request->status !== RegistrationRequestStatus::PENDING) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.request_reviewed');
            }

            $request->update([
                'status' => RegistrationRequestStatus::REJECTED,
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            return $request;
        });
    }

    public function revoke(Representation $representation, string $userId): void
    {
        $representation->update(['revoked_at' => now(), 'revoked_by' => $userId]);
    }

    /**
     * Files a Counter draft signed with the user's password, and records the
     * signature with the hash of the lines filed.
     *
     * @throws IcaTaxRefused
     */
    public function sign(Declaration $draft, CounterUser $user, string $password, ?string $ipAddress, ?string $userAgent): Declaration
    {
        $representation = $this->representation($user, $draft->taxpayer_id);

        if ($representation === null || $draft->filed_via !== FiledVia::COUNTER) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.not_represented');
        }

        if (! $draft->status->isEditable()) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.not_a_draft');
        }

        if (! Hash::check($password, $user->getAuthPassword())) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.signature_failed');
        }

        return DB::transaction(function () use ($draft, $user, $representation, $ipAddress, $userAgent): Declaration {
            $declaration = $this->filings->file($draft, null);
            $declaration->update(['counter_user_id' => $user->id]);

            $declaration->signatures()->create([
                'counter_user_id' => $user->id,
                'method' => 'password',
                'signer_name' => $user->name,
                'signer_identification' => $user->identification_number,
                'role' => $representation->role,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 500),
                'content_hash' => self::contentHash($declaration),
                'signed_at' => now(),
            ]);

            return $declaration->refresh();
        });
    }

    /**
     * sha256 of what was signed: the return, its version and every line.
     */
    public static function contentHash(Declaration $declaration): string
    {
        $declaration->loadMissing('lines');

        return hash('sha256', json_encode([
            'taxpayer' => $declaration->taxpayer_identification,
            'form' => $declaration->form_type->value,
            'year' => $declaration->fiscal_year,
            'period' => $declaration->period,
            'number' => $declaration->number,
            'version' => $declaration->version,
            'lines' => $declaration->lines->mapWithKeys(fn (DeclarationLine $line) => [$line->line->value => MoneyFactory::toDecimalString($line->amount)])->all(),
            'total' => MoneyFactory::toDecimalString($declaration->total_payable),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Whether a Counter draft may still be changed by this user.
     */
    public function canEdit(CounterUser $user, Declaration $declaration): bool
    {
        return $declaration->status === DeclarationStatus::DRAFT
            && $declaration->filed_via === FiledVia::COUNTER
            && $this->representation($user, $declaration->taxpayer_id) !== null;
    }
}
