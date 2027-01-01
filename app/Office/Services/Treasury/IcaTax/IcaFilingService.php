<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Enums\TenantFeature;
use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationResult;
use App\Office\Calculators\Treasury\IcaTax\IcaDeclarationEngine;
use App\Office\Calculators\Treasury\IcaTax\PostingComponent;
use App\Office\Calculators\Treasury\IcaTax\TaxpayerProfile;
use App\Office\Calculators\Treasury\IcaTax\WithholdingInput;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Enums\Treasury\IcaTax\TaxpayerStatus;
use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\DueDate;
use App\Office\Models\Treasury\IcaTax\Establishment;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Models\Treasury\IcaTax\YearSetting;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Services\Parties\IdentificationNumber;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\TaxpayerAccountResolver;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\LocalDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of ICA declarations, shared by Office and (later) Counter:
 * draft, recalculate, file, correct and void.
 *
 * Filing locks the declaration, works it out again on the filing date with
 * the calendar's due date, charges the taxpayer's ledger account and queues
 * its Financiero posting, all in one transaction. A correction is a new
 * draft that replaces the version in force; once filed, the old version is
 * superseded with its open slips, its charge reversed and the new one
 * charged, so the account only moves by the difference, and Financiero gets
 * an adjustment. A return that does not add up is not filed
 * (`DeclarationCharges`).
 *
 * Every action needs the `ica-tax` feature, plus `parties` (a taxpayer is a
 * party) and `treasury-ledger` (the ledger is where ICA balances live).
 * Posting to Financiero follows `FinancieroPostingRecorder`: a posting waits
 * while the entity's Financiero cannot take it.
 */
class IcaFilingService
{
    public function __construct(
        private IcaDeclarationEngine $engine,
        private IcaRuleResolver $rules,
        private TreasuryLedger $ledger,
        private TaxpayerAccountResolver $accounts,
        private DeclarationCharges $charges,
        private FinancieroPostingRecorder $postings,
        private IcaPrefill $prefill,
    ) {}

    /**
     * ICA needs shared parties (the taxpayer is Financiero's tercero) and the
     * ledger (what is owed).
     *
     * @throws IcaTaxRefused when a feature ICA needs is off
     */
    public static function assertAvailable(): void
    {
        if (! TenantFeature::IcaTax->active()) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.feature_off');
        }

        foreach ([TenantFeature::Parties, TenantFeature::TreasuryLedger] as $feature) {
            if (! $feature->active()) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.needs_feature', ['feature' => $feature->label()]);
            }
        }
    }

    /**
     * What the engine's rate filters need to know about the taxpayer.
     */
    public function profileFor(Taxpayer $taxpayer, ?CarbonInterface $on = null): TaxpayerProfile
    {
        $on ??= CarbonImmutable::parse(LocalDate::today());
        $open = $taxpayer->establishments->filter(fn (Establishment $establishment): bool => $establishment->isOpenOn($on));

        return new TaxpayerProfile(
            regime: $taxpayer->regime->value,
            personType: $taxpayer->party->person_type->value,
            establishments: max(1, $open->count()),
            hasSigns: $open->contains(fn (Establishment $establishment): bool => $establishment->has_signs),
            identificationNumber: $taxpayer->party->identification_number,
        );
    }

    /**
     * Works out a declaration without saving anything, for the dense entry
     * page and the staff inspector.
     */
    public function preview(Taxpayer $taxpayer, FormType $formType, int $fiscalYear, ?int $period, DeclarationInput $input, ?Declaration $replaces = null): DeclarationResult
    {
        self::assertAvailable();

        $input = $this->withPrefill($taxpayer, $formType, $fiscalYear, $input)
            ->withDates($input->filedOn, $input->paidOn, $this->dueOn($taxpayer, $formType, $fiscalYear, $period), $replaces?->balance_due);

        return $this->engine->calculate($input, $this->rules->resolve($formType, $fiscalYear, $input->paymentDate()));
    }

    /**
     * Starts a declaration. There may be one draft per return, and none
     * once a version is in force: that one is corrected instead.
     */
    public function draft(Taxpayer $taxpayer, FormType $formType, int $fiscalYear, ?int $period, ActivityType $activityType, DeclarationInput $input, int $installments = 1): Declaration
    {
        self::assertAvailable();
        $this->assertFileable($taxpayer, $formType, $fiscalYear, $period, $installments);
        $input = $this->withPrefill($taxpayer, $formType, $fiscalYear, $input);

        return DB::transaction(function () use ($taxpayer, $formType, $fiscalYear, $period, $activityType, $input, $installments): Declaration {
            $declaration = new Declaration([
                'taxpayer_id' => $taxpayer->id,
                'form_type' => $formType,
                'fiscal_year' => $fiscalYear,
                'period' => $period,
                'version' => 1,
                'status' => DeclarationStatus::DRAFT,
                'calculation_mode' => $input->calculationMode,
                'interest_mode' => YearSetting::forYear($fiscalYear)->interest_mode,
                'activity_type' => $activityType,
                'installments' => $installments,
                'taxpayer_identification' => $taxpayer->party->identification_number,
                'taxpayer_name' => $taxpayer->party->name,
                'inputs' => $input->toArray(),
            ]);

            if (Declaration::query()->where('in_force_key', $declaration->returnKey())->exists()) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.already_in_force');
            }

            $this->assertNoOtherDraft($declaration);
            $declaration->save();
            $this->recalculate($declaration, $input);

            return $declaration;
        });
    }

    /**
     * Saves new inputs on a draft and works it out again.
     */
    public function update(Declaration $draft, ActivityType $activityType, DeclarationInput $input, int $installments): Declaration
    {
        self::assertAvailable();

        return DB::transaction(function () use ($draft, $activityType, $input, $installments): Declaration {
            $declaration = $this->lock($draft);

            if (! $declaration->status->isEditable()) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.not_a_draft');
            }

            $this->assertFileable($declaration->taxpayer, $declaration->form_type, $declaration->fiscal_year, $declaration->period, $installments);
            $input = $this->withPrefill($declaration->taxpayer, $declaration->form_type, $declaration->fiscal_year, $input);
            $declaration->update([
                'activity_type' => $activityType,
                'calculation_mode' => $input->calculationMode,
                'installments' => $installments,
                'inputs' => $input->toArray(),
            ]);
            $this->recalculate($declaration, $input);

            return $declaration;
        });
    }

    /**
     * Starts a correction of the version in force, from its inputs.
     */
    public function correct(Declaration $inForce): Declaration
    {
        self::assertAvailable();

        return DB::transaction(function () use ($inForce): Declaration {
            $original = $this->lock($inForce);

            if ($original->status !== DeclarationStatus::FILED || $original->in_force_key === null) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.not_in_force');
            }

            $correction = $original->replicate([
                'number', 'status', 'filed_on', 'filed_at', 'filed_by', 'voided_at', 'voided_by', 'void_reason', 'in_force_key', 'legacy_id',
                'verification_code', 'filed_via', 'counter_user_id',
            ]);
            $correction->fill([
                'version' => $original->version + 1,
                'replaces_id' => $original->id,
                'status' => DeclarationStatus::DRAFT,
                'interest_mode' => YearSetting::forYear($original->fiscal_year)->interest_mode,
            ]);
            $this->assertNoOtherDraft($correction);
            $correction->save();
            $this->recalculate($correction, DeclarationInput::fromArray($original->inputs)->withDates(CarbonImmutable::parse(LocalDate::today()), null, null));

            return $correction;
        });
    }

    /**
     * Files a draft: numbers it, puts it in force, charges the ledger and
     * queues its posting.
     */
    public function file(Declaration $draft, ?string $userId = null, ?CarbonInterface $filedOn = null): Declaration
    {
        self::assertAvailable();
        $userId ??= auth('office')->id();

        return DB::transaction(function () use ($draft, $userId, $filedOn): Declaration {
            $declaration = $this->lock($draft);

            if (! $declaration->status->isEditable()) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.not_a_draft');
            }

            $replaced = $declaration->replaces_id === null ? null : $this->lock($declaration->replaces);

            if ($replaced !== null && ($replaced->status !== DeclarationStatus::FILED || $replaced->in_force_key === null)) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.not_in_force');
            }

            if ($replaced === null && Declaration::query()->where('in_force_key', $declaration->returnKey())->exists()) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.already_in_force');
            }

            $filedOn = CarbonImmutable::parse($filedOn?->toDateString() ?? LocalDate::today());
            $input = DeclarationInput::fromArray($declaration->inputs)->withDates($filedOn, null, null);
            $this->recalculate($declaration, $input);
            $this->charges->assertAddUp($declaration);

            if ($replaced !== null) {
                $this->voidOpenSlips($replaced);
                $replaced->update(['status' => DeclarationStatus::SUPERSEDED, 'in_force_key' => null]);
            }

            $declaration->update([
                'status' => DeclarationStatus::FILED,
                'number' => $declaration->number ?? $this->nextNumber(),
                'filed_on' => $filedOn,
                'filed_at' => now(),
                'filed_by' => $userId,
                'in_force_key' => $declaration->returnKey(),
                // What the QR on the declaration's PDF names: random, so filed declarations cannot be enumerated.
                'verification_code' => $declaration->verification_code ?? bin2hex(random_bytes(10)),
            ]);

            $transaction = $this->charge($declaration, $replaced, $userId);
            $this->postings->queue($declaration, FinancieroPostingOperation::VOUCHER, $transaction);

            return $declaration->refresh();
        });
    }

    /**
     * Voids the version in force when nothing was paid on it. The version
     * it corrected, if any, is in force again.
     */
    public function void(Declaration $inForce, string $reason, ?string $userId = null): Declaration
    {
        self::assertAvailable();
        $userId ??= auth('office')->id();

        return DB::transaction(function () use ($inForce, $reason, $userId): Declaration {
            $declaration = $this->lock($inForce);

            if ($declaration->status !== DeclarationStatus::FILED || $declaration->in_force_key === null) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.not_in_force');
            }

            if ($declaration->paymentSlips()->where('status', PaymentSlipStatus::PAID)->exists()) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.has_payments');
            }

            $this->voidOpenSlips($declaration);
            $declaration->update([
                'status' => DeclarationStatus::VOIDED,
                'in_force_key' => null,
                'voided_at' => now(),
                'voided_by' => $userId,
                'void_reason' => $reason,
            ]);

            $this->ledger->reverseLatest($declaration, TransactionKind::CHARGE, createdBy: $userId);

            $replaced = $declaration->replaces_id === null ? null : $this->lock($declaration->replaces);

            if ($replaced !== null) {
                $replaced->update(['status' => DeclarationStatus::FILED, 'in_force_key' => $replaced->returnKey()]);
                $this->charge($replaced, null, $userId);
            }

            $this->postings->withdraw($declaration);

            return $declaration->refresh();
        });
    }

    /**
     * The ledger account ICA charges for the taxpayer, linked to its party.
     */
    public function accountFor(Declaration $declaration): TaxpayerAccount
    {
        $account = $this->accounts->forIdentification($declaration->taxpayer_identification, TaxType::ICA, $declaration->taxpayer_name);

        if ($account->party_id === null) {
            $account->forceFill(['party_id' => $declaration->taxpayer->party_id])->save();
        }

        return $account;
    }

    /**
     * Works the declaration out again from its inputs and stores the lines.
     */
    private function recalculate(Declaration $declaration, DeclarationInput $input): DeclarationResult
    {
        $declaration->loadMissing('taxpayer.party', 'replaces');
        $input = $input->withDates(
            $input->filedOn,
            $input->paidOn,
            $this->dueOn($declaration->taxpayer, $declaration->form_type, $declaration->fiscal_year, $declaration->period),
            $declaration->replaces?->balance_due,
        );
        $rules = $this->rules->resolve($declaration->form_type, $declaration->fiscal_year, $input->paymentDate(), $declaration->interest_mode);
        $result = $this->engine->calculate($input, $rules);

        $declaration->lines()->delete();
        $declaration->activities()->delete();
        $declaration->sanctions()->delete();
        $declaration->withholdingDetails()->delete();

        foreach ($result->lines as $line) {
            $declaration->lines()->create([
                'line' => $line->line,
                'concept_id' => $line->conceptId,
                'calculated_amount' => $line->calculated,
                'amount' => $line->amount,
                'is_override' => $line->isOverride(),
                'override_reason' => $line->overrideReason,
                'explanation' => $line->explanation,
            ]);
        }

        foreach ($result->activities as $activity) {
            $declaration->activities()->create([
                'economic_activity_id' => $activity->input->economicActivityId,
                'establishment_id' => $activity->input->establishmentId,
                'activity_code' => $activity->input->code,
                'activity_name' => $activity->input->name,
                'rate_per_mil' => $activity->input->ratePerMil,
                'income' => $activity->input->income,
                'tax' => $activity->tax,
            ]);
        }

        $parties = Party::query()
            ->whereIn('identification_number', array_map(fn (WithholdingInput $row): string => IdentificationNumber::normalize($row->identification), $input->withholdings))
            ->pluck('id', 'identification_number');

        foreach ($input->withholdings as $row) {
            $declaration->withholdingDetails()->create([
                'party_id' => $parties[IdentificationNumber::normalize($row->identification)] ?? null,
                'identification' => IdentificationNumber::normalize($row->identification),
                'name' => $row->name,
                'base' => $row->base,
                'rate_per_mil' => $row->ratePerMil,
                'amount' => $row->withheld(),
            ]);
        }

        foreach ($result->sanctions as $sanction) {
            $declaration->sanctions()->create([
                'sanction_rule_id' => $sanction->ruleId,
                'kind' => $sanction->kind,
                'financiero_code' => $sanction->financieroCode,
                'calculated_amount' => $sanction->calculated,
                'amount' => $sanction->amount,
                'is_override' => $sanction->overrideReason !== null,
                'override_reason' => $sanction->overrideReason,
                'explanation' => $sanction->explanation,
            ]);
        }

        $declaration->update([
            'due_on' => $input->dueOn,
            'inputs' => $input->toArray(),
            'rules_snapshot' => $rules->snapshot(),
            'tax_due' => $result->line(FormLine::TOTAL_TAX),
            'balance_due' => $result->line(FormLine::AMOUNT_TO_PAY),
            'favor_balance' => $result->line(FormLine::FAVOR_BALANCE),
            'total_payable' => $result->total,
            'rounding_adjustment' => $result->roundingAdjustment,
            'posting_components' => array_map(fn (PostingComponent $component): array => $component->toArray(), $result->components),
        ]);

        $declaration->unsetRelation('lines');

        return $result;
    }

    /**
     * An annual return takes what AMS knows for lines 27, 28, 29 and 32 on
     * the lines left blank (`IcaPrefill`); other returns are left as typed.
     */
    private function withPrefill(Taxpayer $taxpayer, FormType $formType, int $fiscalYear, DeclarationInput $input): DeclarationInput
    {
        return $formType === FormType::ANNUAL ? $input->withPrefill($this->prefill->amounts($taxpayer, $fiscalYear)) : $input;
    }

    private function dueOn(Taxpayer $taxpayer, FormType $formType, int $fiscalYear, ?int $period): ?CarbonInterface
    {
        return DueDate::resolve($formType, $fiscalYear, $period, $taxpayer->party->identification_number);
    }

    /**
     * Charges what the declaration leaves owed, after reversing the charge of
     * the version it replaces.
     */
    private function charge(Declaration $declaration, ?Declaration $replaced, ?string $userId): ?Transaction
    {
        $account = $this->accountFor($declaration);

        if ($replaced !== null) {
            $this->ledger->reverseLatest($replaced, TransactionKind::CHARGE, $declaration->filed_on, $userId);
        }

        $entries = $this->charges->entries($declaration);

        if ($entries === []) {
            return null;
        }

        return $this->ledger->charge($account, $declaration, $entries, $declaration->filed_on, $userId, 'Declaración de industria y comercio n.° '.$declaration->number);
    }

    private function assertFileable(Taxpayer $taxpayer, FormType $formType, int $fiscalYear, ?int $period, int $installments): void
    {
        if ($taxpayer->status === TaxpayerStatus::CANCELLED) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.taxpayer_cancelled');
        }

        if (! $formType->isFileable()) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.simple_through_dian');
        }

        if ($formType === FormType::WITHHOLDING && ! $taxpayer->is_withholding_agent) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.not_withholding_agent');
        }

        if ($formType === FormType::SELF_WITHHOLDING && ! $taxpayer->is_self_withholder) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.not_self_withholder');
        }

        if ($formType->isPeriodic() && $period === null) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.period_required', ['form' => $formType->label()]);
        }

        $max = YearSetting::forYear($fiscalYear)->max_installments;

        if ($installments < 1 || $installments > max(1, $max)) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.too_many_installments', ['max' => max(1, $max), 'year' => $fiscalYear]);
        }
    }

    private function assertNoOtherDraft(Declaration $declaration): void
    {
        $exists = Declaration::query()
            ->where('taxpayer_id', $declaration->taxpayer_id)
            ->where('form_type', $declaration->form_type)
            ->where('fiscal_year', $declaration->fiscal_year)
            ->where('period', $declaration->period)
            ->where('status', DeclarationStatus::DRAFT)
            ->exists();

        if ($exists) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.draft_exists');
        }
    }

    /**
     * An open slip collects what its version owed, so it goes with it.
     */
    private function voidOpenSlips(Declaration $declaration): void
    {
        $declaration->paymentSlips()->where('status', PaymentSlipStatus::OPEN)->update(['status' => PaymentSlipStatus::VOIDED, 'voided_at' => now()]);
    }

    private function lock(Declaration $declaration): Declaration
    {
        return Declaration::query()->whereKey($declaration->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * The next declaration number, above every imported Financiero
     * liquidation, whose numbers are kept. The locking read holds the end of
     * the number index until the filing commits, so two filings never take
     * the same number.
     */
    private function nextNumber(): int
    {
        return (int) Declaration::query()->lockForUpdate()->max('number') + 1;
    }
}
