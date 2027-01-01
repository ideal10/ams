<?php

namespace App\Office\Services\Treasury\IcaTax\Import;

use App\Enums\IdType;
use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\PostingComponent;
use App\Office\Calculators\Treasury\IcaTax\TaxpayerProfile;
use App\Office\Calculators\Treasury\IcaTax\WithholdingInput;
use App\Office\Enums\Parties\PersonType;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Enums\Treasury\IcaTax\RepresentativeRole;
use App\Office\Enums\Treasury\IcaTax\SanctionBase;
use App\Office\Enums\Treasury\IcaTax\SanctionKind;
use App\Office\Enums\Treasury\IcaTax\TaxpayerRegime;
use App\Office\Enums\Treasury\IcaTax\TaxpayerStatus;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\IcaTax\Concept;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Models\Treasury\IcaTax\Establishment;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\IcaTax\SanctionRule;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Models\Treasury\IcaTax\TaxpayerRepresentative;
use App\Office\Models\Treasury\IcaTax\YearSetting;
use App\Office\Services\Parties\IdentificationNumber;
use App\Office\Services\Parties\PartyWriter;
use App\Office\Services\Treasury\IcaTax\DeclarationCharges;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\LegacyIcaDefaults;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Money\Money;

/**
 * Moves Financiero's ICA into AMS, section by section (plan, section 5). It
 * only reads the source; every write is keyed by the legacy id, so running
 * it again updates in place instead of duplicating.
 *
 * - preflight: findings only (undated or duplicate concepts, `P13B`, unknown
 *   states, people missing from `terceros`).
 * - catalogs: CIIU activities and rates, sanctions, a year setting per
 *   imported year (imported debt frozen), and the legacy concepts (inactive
 *   until Financiero confirms their accounts).
 * - registry: taxpayers on their parties, representatives, establishments
 *   (both key schemes) and activities (to the main establishment).
 * - declarations: annual returns with their lines exactly as charged, the
 *   newest of each taxpayer and year in force, corrections linked only by a
 *   matching number; 401 rows and `N`/`R` become voids.
 * - withholdings: ReteICA returns with their rows (base and rate unknown).
 * - payments: active ICA cash receipts as paid slips, numbered by receipt.
 * - ledger: opening charges and payments for what was imported. They are
 *   never queued for Financiero, which already booked them.
 */
class LegacyIcaImporter
{
    public const array SECTIONS = ['preflight', 'catalogs', 'registry', 'declarations', 'withholdings', 'payments', 'ledger'];

    /** The note on every ledger transaction the import writes. */
    public const string LEDGER_NOTE = 'Importado de Financiero (dfu:ica-tax)';

    private const string OVERRIDE_REASON = 'Valor importado de Financiero';

    private Connection $source;

    private IcaImportReport $report;

    /** @var array<string, Party|null> */
    private array $parties = [];

    /** @var array<string, Taxpayer|null> by normalized identification */
    private array $taxpayers = [];

    public function __construct(
        private PartyWriter $writer,
        private DeclarationCharges $charges,
        private TreasuryLedger $ledger,
        private ImputationAllocator $allocator,
        private IcaFilingService $filings,
        private PaymentSlipService $slips,
    ) {}

    /**
     * @param  list<string>  $sections  in `SECTIONS` order
     */
    public function run(Connection $source, array $sections, IcaImportReport $report): void
    {
        $this->source = $source;
        $this->report = $report;

        foreach (self::SECTIONS as $section) {
            if (in_array($section, $sections, true)) {
                $this->{$section}();
            }
        }
    }

    /**
     * Compares Financiero and AMS by year and state: declarations and their
     * totals, withholdings, receipts, and what is still owed.
     */
    public function verify(Connection $source, IcaImportReport $report): void
    {
        $this->source = $source;
        $this->report = $report;

        $voided = $this->voidedIds();
        $legacy = $this->table('tesoindustria')->where('tipo_mov', '201')->get();
        $totals = $this->detailRows()->map(fn (object $row) => $this->money($row->totalpagar));

        foreach ($legacy->groupBy(fn (object $row) => (int) $row->vigencia) as $year => $rows) {
            $byState = $rows->groupBy(fn (object $row) => $this->isVoided($row, $voided) ? 'voided' : 'filed');
            $imported = Declaration::query()->where('form_type', FormType::ANNUAL)->where('fiscal_year', $year)->whereNotNull('legacy_id')->get(['id', 'status', 'total_payable', 'legacy_id']);
            $amsByState = $imported->groupBy(fn (Declaration $declaration) => $declaration->status === DeclarationStatus::VOIDED ? 'voided' : 'filed');

            foreach (['filed', 'voided'] as $state) {
                $report->compare('declarations', "{$year}:{$state}:count", (string) count($byState[$state] ?? []), (string) count($amsByState[$state] ?? []));
            }

            $legacyTotal = collect($byState['filed'] ?? [])->reduce(fn (Money $carry, object $row) => $carry->add($totals[(string) $this->legacyNumber($row->id_industria)] ?? MoneyFactory::zero()), MoneyFactory::zero());
            $amsTotal = collect($amsByState['filed'] ?? [])->reduce(fn (Money $carry, Declaration $declaration) => $carry->add($declaration->total_payable), MoneyFactory::zero());
            $report->compare('declarations', "{$year}:filed:total", MoneyFactory::toDecimalString($legacyTotal), MoneyFactory::toDecimalString($amsTotal));
        }

        if ($this->hasTable('tesoindustriaretenciones_cab')) {
            foreach ($this->table('tesoindustriaretenciones_cab')->where('estado', 'S')->get()->groupBy(fn (object $row) => (int) $row->vigencia) as $year => $rows) {
                $imported = Declaration::query()->where('form_type', FormType::WITHHOLDING)->where('fiscal_year', $year)->where('legacy_id', 'like', 'ret:%')->where('status', '!=', DeclarationStatus::VOIDED)->get(['total_payable']);
                $report->compare('withholdings', "{$year}:count", (string) $rows->count(), (string) $imported->count());
                $report->compare('withholdings', "{$year}:total", MoneyFactory::toDecimalString($rows->reduce(fn (Money $carry, object $row) => $carry->add($this->money($row->valor))->add($this->money($row->sanciones))->add($this->money($row->intereses)), MoneyFactory::zero())), MoneyFactory::toDecimalString($imported->reduce(fn (Money $carry, Declaration $declaration) => $carry->add($declaration->total_payable), MoneyFactory::zero())));
            }
        }

        $receipts = $this->receiptRows();
        $slips = PaymentSlip::query()->whereNotNull('legacy_receipt_id')->get(['total']);
        $report->compare('receipts', 'count', (string) $receipts->count(), (string) $slips->count());
        $report->compare('receipts', 'total', MoneyFactory::toDecimalString($receipts->reduce(fn (Money $carry, object $row) => $carry->add($this->money($row->valor)), MoneyFactory::zero())), MoneyFactory::toDecimalString($slips->reduce(fn (Money $carry, PaymentSlip $slip) => $carry->add($slip->total), MoneyFactory::zero())));

        // Open balances: what each imported return in force charged, less what was paid on it, against the ledger.
        $expected = MoneyFactory::zero();
        $actual = MoneyFactory::zero();

        foreach (Declaration::query()->whereNotNull('legacy_id')->whereNotNull('in_force_key')->with('paymentSlips')->get() as $declaration) {
            $charged = ImputationAllocator::total($this->charges->entries($declaration));
            $paid = $this->paidOnReturn($declaration);
            $owed = $charged->subtract($paid);
            $expected = $expected->add($owed->isNegative() ? MoneyFactory::zero() : $owed);
            $actual = $actual->add(ImputationAllocator::total(array_filter($this->slips->outstanding($declaration), fn (LedgerEntry $entry) => $entry->concept !== LedgerConcept::CREDIT_BALANCE)));
        }

        $report->compare('balances', 'open', MoneyFactory::toDecimalString($expected), MoneyFactory::toDecimalString($actual));
    }

    private function preflight(): void
    {
        $section = 'preflight';

        if ($this->hasTable('tesoingresos_ica_det')) {
            foreach ($this->table('tesoingresos_ica_det')->get() as $row) {
                if (trim((string) $row->vigencia) === '') {
                    $this->report->warn($section, 'tesoingresos_ica_det', $row->id_det ?? null, "Concepto {$row->concepto} del ingreso {$row->codigo} sin vigencia.");
                }

                if (trim((string) $row->concepto) === 'P13B') {
                    $this->report->warn($section, 'tesoingresos_ica_det', $row->id_det ?? null, 'Concepto P13B: el anticipo anterior se contabiliza como P13 en AMS; revise sus cuentas.');
                }
            }

            $duplicates = $this->table('tesoingresos_ica_det')
                ->select('codigo', 'concepto', 'vigencia', DB::raw('count(*) as total'))
                ->groupBy('codigo', 'concepto', 'vigencia')
                ->havingRaw('count(*) > 1')
                ->get();

            foreach ($duplicates as $row) {
                $this->report->warn($section, 'tesoingresos_ica_det', null, "Concepto {$row->concepto} del ingreso {$row->codigo} repetido {$row->total} veces en la vigencia {$row->vigencia}.");
            }
        }

        foreach ($this->table('tesoindustria')->whereNotIn('estado', ['S', 'P', 'N', 'R', 'H'])->get() as $row) {
            $this->report->warn($section, 'tesoindustria', $this->legacyNumber($row->id_industria), "Estado desconocido '{$row->estado}'.");
        }

        $known = $this->table('terceros')->pluck('cedulanit')->map(fn ($number) => IdentificationNumber::normalize((string) $number))->flip();

        foreach ($this->table('tesoindustria')->where('tipo_mov', '201')->get() as $row) {
            if (! isset($known[IdentificationNumber::normalize((string) $row->tercero)])) {
                $this->report->warn($section, 'tesoindustria', $this->legacyNumber($row->id_industria), "El tercero {$row->tercero} no está en terceros.");
            }
        }

        foreach ($this->detailRows() as $id => $row) {
            if ((float) $row->formulario_id22 !== 0.0 || (float) $row->formulario_id24 !== 0.0) {
                $this->report->warn($section, 'tesoindustria_det', $id, 'Usa los renglones 22 o 24, que Financiero no contabilizaba: se importan sin código de concepto.');
            }
        }

        if ($this->hasTable('tesorepresentantelegal')) {
            foreach ($this->table('tesorepresentantelegal')->get() as $row) {
                if (! isset($known[IdentificationNumber::normalize((string) $row->cedulanit)])) {
                    $this->report->warn($section, 'tesorepresentantelegal', $row->id, "El inscrito {$row->cedulanit} no está en terceros.");
                }
            }
        }

        $this->report->count($section, 'findings', count($this->report->warnings));
    }

    private function catalogs(): void
    {
        $section = 'catalogs';

        foreach ($this->table('codigosciiu')->get() as $row) {
            $activity = EconomicActivity::query()->updateOrCreate(
                ['code' => trim((string) $row->codigo), 'ciiu_version' => trim((string) ($row->version ?? '')) ?: null],
                [
                    'name' => trim((string) $row->nombre),
                    'activity_type' => $this->activityTypeForSection((string) ($row->seccion ?? '')),
                    'section_code' => trim((string) ($row->seccion ?? '')) ?: null,
                    'division_code' => trim((string) ($row->division ?? '')) ?: null,
                    'group_code' => trim((string) ($row->grupo ?? '')) ?: null,
                    'is_active' => true,
                ],
            );
            // Financiero keeps one rate per code, with no dates: it is kept as the rate since 2000.
            $activity->rates()->updateOrCreate(['valid_from_year' => 2000], ['rate_per_mil' => (string) ($row->porcentaje ?? '0')]);
            $this->report->count($section, 'activities');
        }

        if ($this->hasTable('tesosanciones')) {
            foreach ($this->table('tesosanciones')->get() as $row) {
                SanctionRule::query()->updateOrCreate(['kind' => SanctionKind::OTHER, 'name' => trim((string) $row->nombre)], [
                    'valid_from_year' => 2000,
                    'base' => SanctionBase::TOTAL_TAX,
                    'rate' => (string) ($row->porcentaje ?? '0'),
                    'per_month' => false,
                    'financiero_code' => FormLine::SANCTIONS->defaultFinancieroCode(),
                    'is_active' => ($row->estado ?? 'S') === 'S',
                ]);
                $this->report->count($section, 'sanctions');
            }
        }

        $parameters = $this->table('tesoparametros')->orderByRaw("CASE WHEN estado = 'S' THEN 0 ELSE 1 END")->first();
        $years = $this->table('tesoindustria')->distinct()->pluck('vigencia')->map(fn ($year) => (int) $year)->filter()->sort()->values();

        foreach ($years as $year) {
            if (YearSetting::query()->where('fiscal_year', $year)->doesntExist()) {
                YearSetting::create([
                    'fiscal_year' => $year,
                    'round_activity_tax' => ($parameters->actreondeoica ?? 'N') === 'S',
                    'interest_mode' => InterestMode::FROZEN,
                    'max_installments' => 12,
                    'notes' => 'Creado por dfu:ica-tax: la deuda importada queda congelada.',
                ]);
                $this->report->count($section, 'year_settings');
            }
        }

        if (Concept::query()->doesntExist() && $parameters !== null) {
            $flag = fn (string $column): bool => ($parameters->{$column} ?? 'N') === 'S';
            app(LegacyIcaDefaults::class)->install(
                (int) ($years->first() ?? LocalDate::at()->year),
                (string) ($parameters->tmindustria ?? '0'),
                $this->conceptPercentage('05'),
                $this->conceptPercentage('06'),
                ['industria' => $flag('desindustria'), 'avisos' => $flag('desavisos'), 'bomberil' => $flag('desbomberil')],
                ['industria' => $flag('intindustria'), 'avisos' => $flag('intavisos'), 'bomberil' => $flag('intbomberil')],
            );
            $this->report->count($section, 'concepts', Concept::query()->count());
        }
    }

    private function registry(): void
    {
        $section = 'registry';

        if (! $this->hasTable('tesorepresentantelegal')) {
            return;
        }

        foreach ($this->table('tesorepresentantelegal')->orderBy('id')->get() as $row) {
            $party = $this->party((string) $row->cedulanit, (string) ($row->nom_comercial ?? ''), $section, 'tesorepresentantelegal', $row->id);

            if ($party === null) {
                continue;
            }

            $legacyId = 'rl:'.$row->id;
            $other = Taxpayer::query()->where('party_id', $party->id)->where(fn ($query) => $query->whereNull('legacy_id')->orWhere('legacy_id', '!=', $legacyId))->first();

            if ($other !== null) {
                $this->report->warn($section, 'tesorepresentantelegal', $row->id, "El tercero {$party->identification_number} ya está inscrito (".($other->legacy_id ?? $other->id).'); esta inscripción no se importa.');

                continue;
            }

            $registration = trim((string) ($row->matricula ?? '')) ?: null;

            if ($registration !== null && Taxpayer::query()->where('registration_number', $registration)->where(fn ($query) => $query->whereNull('legacy_id')->orWhere('legacy_id', '!=', $legacyId))->exists()) {
                $this->report->warn($section, 'tesorepresentantelegal', $row->id, "Matrícula {$registration} repetida: se importa sin matrícula.");
                $registration = null;
            }

            $cancelled = ($row->estado ?? 'S') === 'N';
            $taxpayer = Taxpayer::query()->updateOrCreate(['legacy_id' => $legacyId], [
                'party_id' => $party->id,
                'registration_number' => $registration,
                'commercial_name' => trim((string) ($row->nom_comercial ?? '')) ?: null,
                'regime' => (string) ($row->tipo_matricula ?? '1') === '2' ? TaxpayerRegime::SIMPLE : TaxpayerRegime::ORDINARY,
                'status' => $cancelled ? TaxpayerStatus::CANCELLED : TaxpayerStatus::ACTIVE,
                'is_withholding_agent' => ($row->estado_retenedor ?? 'N') === 'S',
                'is_self_withholder' => ($row->estado_autoretenedor ?? 'N') === 'S',
                'is_large_taxpayer' => ($row->estado_gran ?? 'N') === 'S',
                'registered_on' => $this->date($row->fecha_inicio ?? null) ?? $this->date($row->fecha ?? null) ?? LocalDate::today(),
                'cancelled_on' => $cancelled ? ($this->date($row->fecha_novedad ?? null) ?? $this->date($row->fecha ?? null)) : null,
            ]);
            $this->taxpayers[$party->identification_number] = $taxpayer;
            $this->report->count($section, 'taxpayers');
        }

        if ($this->hasTable('tesorepresentantesecundario')) {
            foreach ($this->table('tesorepresentantesecundario')->where('estado', 'S')->get() as $row) {
                $taxpayer = Taxpayer::query()->where('legacy_id', 'rl:'.$row->representante_id)->first();
                $party = $taxpayer === null ? null : $this->party((string) $row->cedulanit, '', $section, 'tesorepresentantesecundario', $row->representante_id);

                if ($taxpayer === null || $party === null) {
                    continue;
                }

                $role = match (mb_strtolower(trim((string) $row->tipo))) {
                    'suplente', 's' => RepresentativeRole::ALTERNATE,
                    'poseedor' => RepresentativeRole::HOLDER,
                    default => RepresentativeRole::PRINCIPAL,
                };
                TaxpayerRepresentative::query()->updateOrCreate(
                    ['taxpayer_id' => $taxpayer->id, 'party_id' => $party->id, 'role' => $role],
                    ['valid_from' => $taxpayer->registered_on],
                );
                $this->report->count($section, 'representatives');
            }
        }

        if ($this->hasTable('tesoestablecimiento')) {
            foreach ($this->table('tesoestablecimiento')->orderBy('id')->get() as $row) {
                // Two key schemes: the new register links by representante_id, the old one by the owner's number.
                $taxpayer = filled($row->representante_id ?? null)
                    ? Taxpayer::query()->where('legacy_id', 'rl:'.$row->representante_id)->first()
                    : $this->taxpayerFor((string) ($row->cedulanit ?? ''));

                if ($taxpayer === null) {
                    $this->report->warn($section, 'tesoestablecimiento', $row->id, 'Establecimiento sin inscrito conocido; no se importa.');

                    continue;
                }

                Establishment::query()->updateOrCreate(['legacy_id' => 'est:'.$row->id], [
                    'taxpayer_id' => $taxpayer->id,
                    'name' => trim((string) ($row->razonsocial ?? '')) ?: 'ESTABLECIMIENTO',
                    'address' => trim((string) ($row->direccion ?? '')) ?: null,
                    'phone' => trim((string) ($row->telefono ?? '')) ?: null,
                    'email' => trim((string) ($row->correo ?? '')) ?: null,
                    'mercantile_registration' => trim((string) ($row->matricula ?? '')) ?: null,
                    'employees' => is_numeric($row->empleados ?? null) ? (int) $row->empleados : null,
                    'assets' => is_numeric($row->valoractivos ?? null) ? $this->money($row->valoractivos) : null,
                    'opened_on' => $this->date($row->fechainicio ?? null),
                    'closed_on' => ($row->estado ?? 'S') === 'N' ? ($this->date($row->fechainicio ?? null) ?? LocalDate::today()) : null,
                    'is_main' => $taxpayer->establishments()->where('is_main', true)->where(fn ($query) => $query->whereNull('legacy_id')->orWhere('legacy_id', '!=', 'est:'.$row->id))->doesntExist(),
                ]);
                $this->report->count($section, 'establishments');
            }
        }

        if ($this->hasTable('tesoestablecimientociiu')) {
            foreach ($this->table('tesoestablecimientociiu')->where('estado', 'S')->get() as $row) {
                $taxpayer = Taxpayer::query()->where('legacy_id', 'rl:'.$row->idrepresentantelegal)->first();
                $activity = EconomicActivity::query()->where('code', trim((string) $row->ciiu))->orderByDesc('ciiu_version')->first();

                if ($taxpayer === null || $activity === null) {
                    $this->report->warn($section, 'tesoestablecimientociiu', $row->id, "Actividad {$row->ciiu} sin inscrito o sin código CIIU; no se importa.");

                    continue;
                }

                $establishment = $taxpayer->establishments()->where('is_main', true)->first();

                if ($establishment === null) {
                    $establishment = $taxpayer->establishments()->create(['name' => 'PRINCIPAL', 'is_main' => true, 'opened_on' => $taxpayer->registered_on, 'legacy_id' => 'main:'.$taxpayer->legacy_id]);
                    $this->report->warn($section, 'tesoestablecimientociiu', $row->id, "El inscrito {$taxpayer->legacy_id} no tenía establecimientos: sus actividades quedan en uno principal creado por la importación.");
                }

                $establishment->activities()->updateOrCreate(['economic_activity_id' => $activity->id], [
                    'is_primary' => in_array(mb_strtolower(trim((string) $row->tipo)), ['p', 'principal'], true),
                    'valid_from' => $this->date($row->fecha ?? null) ?? $taxpayer->registered_on,
                ]);
                $this->report->count($section, 'activities');
            }
        }
    }

    private function declarations(): void
    {
        $section = 'declarations';
        $voided = $this->voidedIds();
        $details = $this->detailRows();
        $bases = $this->hasTable('tesoindustria_gra')
            ? $this->table('tesoindustria_gra')->get()->keyBy(fn (object $row) => (string) $this->legacyNumber($row->id_industria))
            : collect();

        foreach ($this->table('tesoindustria')->where('tipo_mov', '201')->orderBy('id_industria')->get() as $row) {
            $number = $this->legacyNumber($row->id_industria);
            $detail = $details[(string) $number] ?? null;

            if ($detail === null) {
                $this->report->warn($section, 'tesoindustria', $number, 'Sin detalle en tesoindustria_det; no se importa.');

                continue;
            }

            $taxpayer = $this->taxpayerFor((string) $row->tercero, createWithDate: (string) $row->fecha, section: $section, legacyId: $number);

            if ($taxpayer === null) {
                continue;
            }

            if ($bases->has((string) $number) === false) {
                $this->report->warn($section, 'tesoindustria', $number, 'Sin renglones 8 a 19 (tesoindustria_gra): se importan en cero.');
            }

            $lines = $this->annualLines($detail, $bases[(string) $number] ?? null);
            $isVoided = $this->isVoided($row, $voided);
            $numberTaken = Declaration::query()->where('number', $number)->where(fn ($query) => $query->whereNull('legacy_id')->orWhere('legacy_id', '!=', (string) $number))->exists();

            if ($numberTaken) {
                $this->report->warn($section, 'tesoindustria', $number, "AMS ya usó el número {$number}: se importa sin número.");
            }

            DB::transaction(function () use ($row, $number, $numberTaken, $detail, $taxpayer, $lines, $isVoided, $section): void {
                $declaration = Declaration::query()->firstOrNew(['legacy_id' => (string) $number]);

                // Once AMS corrected it or issued a slip for it, the import leaves it as it is.
                if ($declaration->exists && ($declaration->replacement()->whereNull('legacy_id')->exists() || $declaration->paymentSlips()->whereNull('legacy_receipt_id')->exists())) {
                    $this->report->warn($section, 'tesoindustria', $number, 'Ya tiene movimientos en AMS; no se actualiza.');

                    return;
                }

                $this->fillImported($declaration, $taxpayer, FormType::ANNUAL, (int) $row->vigencia, null, (string) $row->fecha, $lines, $this->annualComponents($lines, $detail), [
                    'number' => $numberTaken ? null : $number,
                    'status' => $isVoided ? DeclarationStatus::VOIDED : DeclarationStatus::FILED,
                    'calculation_mode' => (string) $row->tipcalculo === '1' ? CalculationMode::AUTOMATIC : CalculationMode::MANUAL,
                    'activity_type' => match ((string) $row->tipoingreso) {
                        '02' => ActivityType::INDUSTRIAL,
                        '03' => ActivityType::SERVICES,
                        default => ActivityType::COMMERCIAL,
                    },
                    'installments' => max(1, (int) $row->ncuotas),
                    'voided_at' => $isVoided ? ($this->startOf($row->fecha_reversion ?? null) ?? $this->startOf($row->fecha)) : null,
                    'void_reason' => $isVoided ? (trim((string) ($row->concepto_reversion ?? '')) ?: 'Anulada en Financiero') : null,
                ], new DeclarationInput(
                    CalculationMode::MANUAL,
                    $this->profile($taxpayer, max(1, (int) ($row->nestablecimientos ?? 1))),
                    CarbonImmutable::parse($this->date($row->fecha) ?? LocalDate::today()),
                    amounts: array_intersect_key($lines, array_flip(array_map(fn (FormLine $line) => $line->value, FormLine::inputs()))),
                    manualAmounts: array_intersect_key($lines, array_flip(array_map(fn (FormLine $line) => $line->value, FormLine::conceptLines()))),
                    overrides: collect([FormLine::SANCTIONS, FormLine::DISCOUNT, FormLine::INTEREST])
                        ->filter(fn (FormLine $line) => ! $lines[$line->value]->isZero())
                        ->mapWithKeys(fn (FormLine $line) => [$line->value => ['amount' => $lines[$line->value], 'reason' => self::OVERRIDE_REASON]])
                        ->all(),
                    interestPercentage: (float) $detail->formulario_id37p > 0 ? (string) $detail->formulario_id37p : null,
                ));

                $declaration->activities()->delete();
                $declaration->sanctions()->delete();

                if ($this->hasTable('tesoindustria_ciiu')) {
                    foreach ($this->table('tesoindustria_ciiu')->where('id_industria', $number)->where('estado', 'S')->get() as $activity) {
                        $code = trim((string) $activity->codigociiu);
                        $economicActivity = EconomicActivity::query()->where('code', $code)->orderByDesc('ciiu_version')->first();
                        $declaration->activities()->create([
                            'economic_activity_id' => $economicActivity?->id,
                            'activity_code' => $code,
                            'activity_name' => $economicActivity->name ?? $code,
                            'rate_per_mil' => (string) ($activity->tarifa ?? '0'),
                            'income' => $this->money($activity->ingreso),
                            'tax' => $this->money($activity->valor),
                        ]);
                    }
                }

                if ($this->hasTable('tesoindustria_san')) {
                    foreach ($this->table('tesoindustria_san')->where('id_industria', $number)->where('estado', 'S')->get() as $sanction) {
                        $declaration->sanctions()->create([
                            'kind' => SanctionKind::OTHER,
                            'financiero_code' => FormLine::SANCTIONS->defaultFinancieroCode(),
                            'calculated_amount' => $this->money($sanction->ddesvalores),
                            'amount' => $this->money($sanction->ddesvalores),
                            'explanation' => ['rule' => trim((string) $sanction->dndescuentos), 'rate' => (string) $sanction->dporcentajes, 'imported' => true],
                        ]);
                    }
                }
            });

            $this->report->count($section, $isVoided ? 'voided' : 'filed');
        }

        $this->resolveVersions($section, FormType::ANNUAL, fn (Declaration $declaration) => $declaration->fiscal_year);
    }

    private function withholdings(): void
    {
        $section = 'withholdings';

        if (! $this->hasTable('tesoindustriaretenciones_cab')) {
            return;
        }

        $rows = $this->hasTable('tesoindustriaretenciones_det') ? $this->table('tesoindustriaretenciones_det')->where('estado', 'S')->get()->groupBy('id_cab') : collect();

        foreach ($this->table('tesoindustriaretenciones_cab')->orderBy('id')->get() as $row) {
            $agent = $this->taxpayerFor((string) $row->tercero, createWithDate: (string) $row->fecha, section: $section, legacyId: $row->id);

            if ($agent === null) {
                continue;
            }

            if (! $agent->is_withholding_agent) {
                $agent->update(['is_withholding_agent' => true]);
            }

            $withheld = $this->money($row->valor);
            $sanctions = $this->money($row->sanciones);
            $interest = $this->money($row->intereses);
            $total = $withheld->add($sanctions)->add($interest);
            $details = collect($rows[$row->id] ?? []);
            $sumOfRows = $details->reduce(fn (Money $carry, object $detail) => $carry->add($this->money($detail->valor)), MoneyFactory::zero());

            if (! $sumOfRows->equals($withheld)) {
                $this->report->warn($section, 'tesoindustriaretenciones_cab', $row->id, 'Las filas suman '.MoneyFactory::toDecimalString($sumOfRows).' y el encabezado '.MoneyFactory::toDecimalString($withheld).': se importa el encabezado.');
            }

            $lines = [
                FormLine::TOTAL_TAX->value => $withheld,
                FormLine::SANCTIONS->value => $sanctions,
                FormLine::BALANCE_DUE->value => $withheld->add($sanctions),
                FormLine::FAVOR_BALANCE->value => MoneyFactory::zero(),
                FormLine::AMOUNT_TO_PAY->value => $withheld->add($sanctions),
                FormLine::INTEREST->value => $interest,
                FormLine::TOTAL_TO_PAY->value => $total,
                FormLine::TOTAL_WITH_VOLUNTARY->value => $total,
            ];
            $components = [
                new PostingComponent(FormLine::TOTAL_TAX, 'P11', LedgerConcept::ICA, $withheld, 'Retenciones de industria y comercio'),
                new PostingComponent(FormLine::SANCTIONS, FormLine::SANCTIONS->defaultFinancieroCode(), LedgerConcept::ICA_SANCTION, $sanctions, 'Sanciones'),
                new PostingComponent(FormLine::INTEREST, 'P16', LedgerConcept::ICA_INTEREST, $interest, 'Intereses de mora', 'P11'),
            ];
            $isVoided = in_array($row->estado, ['N', 'R'], true);

            DB::transaction(function () use ($row, $agent, $lines, $components, $isVoided, $details): void {
                $declaration = Declaration::query()->firstOrNew(['legacy_id' => 'ret:'.$row->id]);
                $this->fillImported($declaration, $agent, FormType::WITHHOLDING, (int) $row->vigencia, $this->withholdingPeriod($row), (string) $row->fecha, $lines, array_values(array_filter($components, fn (PostingComponent $component) => ! $component->amount->isZero())), [
                    'number' => null,
                    'status' => $isVoided ? DeclarationStatus::VOIDED : DeclarationStatus::FILED,
                    'calculation_mode' => CalculationMode::MANUAL,
                    'activity_type' => ActivityType::COMMERCIAL,
                    'installments' => 1,
                    'voided_at' => $isVoided ? $this->startOf($row->fecha) : null,
                    'void_reason' => $isVoided ? 'Anulada en Financiero' : null,
                ], new DeclarationInput(
                    CalculationMode::MANUAL,
                    $this->profile($agent),
                    CarbonImmutable::parse($this->date($row->fecha) ?? LocalDate::today()),
                    overrides: collect([FormLine::SANCTIONS, FormLine::INTEREST])
                        ->filter(fn (FormLine $line) => ! $lines[$line->value]->isZero())
                        ->mapWithKeys(fn (FormLine $line) => [$line->value => ['amount' => $lines[$line->value], 'reason' => self::OVERRIDE_REASON]])
                        ->all(),
                    withholdings: $details->map(fn (object $detail) => new WithholdingInput(IdentificationNumber::normalize((string) $detail->tercero), $this->nameOf((string) $detail->tercero), $this->money($detail->valor)))->values()->all(),
                ));

                $declaration->withholdingDetails()->delete();

                foreach ($details as $detail) {
                    $identification = IdentificationNumber::normalize((string) $detail->tercero);
                    $declaration->withholdingDetails()->create([
                        'party_id' => Party::query()->where('identification_number', $identification)->value('id'),
                        'identification' => $identification,
                        'name' => $this->nameOf((string) $detail->tercero),
                        'amount' => $this->money($detail->valor),
                    ]);
                }
            });

            $this->report->count($section, $isVoided ? 'voided' : 'filed');
        }

        $this->resolveVersions($section, FormType::WITHHOLDING, fn (Declaration $declaration) => $declaration->fiscal_year.':'.$declaration->period);
    }

    private function payments(): void
    {
        $section = 'payments';
        $declarations = Declaration::query()->where('form_type', FormType::ANNUAL)->whereNotNull('legacy_id')->get()->keyBy('legacy_id');
        $installments = [];

        foreach ($this->receiptRows() as $row) {
            $declaration = $declarations[(string) $this->legacyNumber($row->id_recaudo)] ?? null;

            if ($declaration === null) {
                $this->report->warn($section, 'tesoreciboscaja', $this->legacyNumber($row->id_recibos), "Recibo de una liquidación {$row->id_recaudo} que no se importó.");

                continue;
            }

            if ($declaration->status === DeclarationStatus::VOIDED) {
                $this->report->warn($section, 'tesoreciboscaja', $this->legacyNumber($row->id_recibos), "Recibo activo de la liquidación anulada {$row->id_recaudo}: se importa como pago para revisión.");
            }

            $installments[$declaration->id] = ($installments[$declaration->id] ?? 0) + 1;
            $date = $this->date($row->fecha) ?? LocalDate::today();

            PaymentSlip::query()->updateOrCreate(['legacy_receipt_id' => $this->legacyNumber($row->id_recibos)], [
                'number' => null,
                'declaration_id' => $declaration->id,
                'installment' => $declaration->installments > 1 ? $installments[$declaration->id] : null,
                'status' => PaymentSlipStatus::PAID,
                'capital' => $this->money($row->valor),
                'interest' => MoneyFactory::zero(),
                'discount' => MoneyFactory::zero(),
                'total' => $this->money($row->valor),
                'breakdown' => [],
                'issued_on' => $date,
                'expires_on' => $date,
                'paid_at' => $date,
                'payment_reference' => 'Financiero recibo de caja '.$this->legacyNumber($row->id_recibos),
            ]);
            $this->report->count($section, 'receipts');
        }

        // A ReteICA return was paid at the bank when it was recorded: it gets one paid slip.
        foreach (Declaration::query()->where('form_type', FormType::WITHHOLDING)->where('legacy_id', 'like', 'ret:%')->where('status', '!=', DeclarationStatus::VOIDED)->get() as $declaration) {
            if (! $declaration->total_payable->isPositive()) {
                continue;
            }

            PaymentSlip::query()->updateOrCreate(['declaration_id' => $declaration->id, 'payment_reference' => 'Financiero retención '.substr((string) $declaration->legacy_id, 4)], [
                'number' => null,
                'status' => PaymentSlipStatus::PAID,
                'capital' => $declaration->total_payable,
                'interest' => MoneyFactory::zero(),
                'discount' => MoneyFactory::zero(),
                'total' => $declaration->total_payable,
                'breakdown' => [],
                'issued_on' => $declaration->filed_on,
                'expires_on' => $declaration->filed_on,
                'paid_at' => $declaration->filed_on,
            ]);
            $this->report->count($section, 'withholding_payments');
        }
    }

    private function ledger(): void
    {
        $section = 'ledger';

        foreach (Declaration::query()->whereNotNull('legacy_id')->whereNotNull('in_force_key')->orderBy('filed_on')->get() as $declaration) {
            if ($this->ledger->latestStanding($declaration, TransactionKind::CHARGE) !== null) {
                continue;
            }

            try {
                $this->charges->assertAddUp($declaration);
            } catch (IcaTaxRefused) {
                $this->report->warn($section, 'declaration', $declaration->legacy_id, 'Sus renglones no suman el total a pagar: se carga lo que suman; revise su saldo.');
            }

            $entries = $this->charges->entries($declaration);

            if ($entries !== []) {
                $this->ledger->charge($this->filings->accountFor($declaration), $declaration, $entries, $declaration->filed_on, null, self::LEDGER_NOTE);
                $this->report->count($section, 'charges');
            }
        }

        $slips = PaymentSlip::query()
            ->where('status', PaymentSlipStatus::PAID)
            ->whereHas('declaration', fn ($query) => $query->whereNotNull('legacy_id'))
            ->where(fn ($query) => $query->whereNotNull('legacy_receipt_id')->orWhere('payment_reference', 'like', 'Financiero retención %'))
            ->with('declaration')
            ->orderBy('paid_at')
            ->get();

        foreach ($slips as $slip) {
            if ($this->ledger->latestStanding($slip, TransactionKind::PAYMENT) !== null) {
                continue;
            }

            $open = array_values(array_filter($this->slips->outstanding($slip->declaration), fn (LedgerEntry $entry) => $entry->concept !== LedgerConcept::CREDIT_BALANCE));
            $allocation = $this->allocator->allocate($slip->total, $open);

            DB::transaction(function () use ($slip, $allocation): void {
                $this->ledger->payAllocated($this->filings->accountFor($slip->declaration), $slip, $allocation, $slip->paid_at, null, self::LEDGER_NOTE);
                $slip->update(['breakdown' => array_map(fn (LedgerEntry $entry) => [
                    'concept' => $entry->concept->value,
                    'concept_code' => $entry->conceptCode,
                    'fiscal_year' => $entry->fiscalYear,
                    'period' => $entry->period,
                    'amount' => MoneyFactory::toDecimalString($entry->amount),
                    'kind' => 'capital',
                ], $allocation)]);
            });
            $this->report->count($section, 'payments');
        }
    }

    /**
     * Writes an imported declaration with its lines exactly as charged.
     *
     * @param  array<int, Money>  $lines  by line number
     * @param  list<PostingComponent>  $components
     * @param  array<string, mixed>  $attributes
     */
    private function fillImported(Declaration $declaration, Taxpayer $taxpayer, FormType $formType, int $year, ?int $period, string $filedOn, array $lines, array $components, array $attributes, DeclarationInput $input): void
    {
        $taxpayer->loadMissing('party');
        $amountToPay = $lines[FormLine::AMOUNT_TO_PAY->value];
        $rounding = $lines[FormLine::TOTAL_TO_PAY->value]->subtract($amountToPay->subtract($lines[FormLine::DISCOUNT->value] ?? MoneyFactory::zero())->add($lines[FormLine::INTEREST->value]));
        $filedOn = $this->date($filedOn) ?? LocalDate::today();

        $declaration->fill([
            ...$attributes,
            'taxpayer_id' => $taxpayer->id,
            'form_type' => $formType,
            'fiscal_year' => $year,
            'period' => $period,
            'version' => $declaration->version ?? 1,
            'interest_mode' => InterestMode::FROZEN,
            'filed_on' => $filedOn,
            'filed_at' => LocalDate::startOfDay($filedOn),
            'taxpayer_identification' => $taxpayer->party->identification_number,
            'taxpayer_name' => $taxpayer->party->name,
            'tax_due' => $lines[FormLine::TOTAL_TAX->value],
            'balance_due' => $amountToPay,
            'favor_balance' => $lines[FormLine::FAVOR_BALANCE->value],
            'total_payable' => $lines[FormLine::TOTAL_WITH_VOLUNTARY->value],
            'rounding_adjustment' => $rounding,
            'inputs' => $input->toArray(),
            'rules_snapshot' => ['imported' => true, 'source' => 'dfu:ica-tax'],
            'posting_components' => array_map(fn (PostingComponent $component) => $component->toArray(), $components),
        ]);

        if ($attributes['status'] === DeclarationStatus::VOIDED) {
            $declaration->in_force_key = null;
        }

        $declaration->save();
        $declaration->lines()->delete();

        foreach ($lines as $line => $amount) {
            $declaration->lines()->create(['line' => $line, 'calculated_amount' => $amount, 'amount' => $amount, 'explanation' => ['imported' => true]]);
        }
    }

    /**
     * The newest imported version of each return is in force, older ones are
     * superseded; a correction is linked to the one it names only when that
     * number is a declaration of the same taxpayer and return.
     *
     * @param  \Closure(Declaration): string|int  $returnOf
     */
    private function resolveVersions(string $section, FormType $formType, \Closure $returnOf): void
    {
        $imported = Declaration::query()
            ->where('form_type', $formType)
            ->whereNotNull('legacy_id')
            ->where('status', '!=', DeclarationStatus::VOIDED)
            ->get()
            ->sortBy(fn (Declaration $declaration) => [$declaration->filed_on?->toDateString(), $declaration->number ?? 0, $declaration->legacy_id])
            ->groupBy(fn (Declaration $declaration) => $declaration->taxpayer_id.':'.$returnOf($declaration));
        $corrections = $formType === FormType::ANNUAL
            ? $this->table('tesoindustria')->where('tipo_mov', '201')->pluck('numcorreccion', 'id_industria')->mapWithKeys(fn ($value, $key) => [(string) $this->legacyNumber($key) => trim((string) $value)])
            : collect();

        foreach ($imported as $versions) {
            $versions = $versions->values();
            $latest = $versions->last();

            if (Declaration::query()->where('in_force_key', $latest->returnKey())->whereNull('legacy_id')->exists()) {
                $this->report->warn($section, 'declaration', $latest->legacy_id, 'AMS ya tiene una versión vigente de esta declaración: la importada queda como corregida.');
                $latest = null;
            }

            foreach ($versions as $index => $declaration) {
                $named = $corrections[(string) $declaration->legacy_id] ?? '';
                $replaces = $named === '' ? null : $versions->first(fn (Declaration $other) => $other->legacy_id === $named || (string) $other->number === $named);

                if ($named !== '' && $replaces === null) {
                    $this->report->warn($section, 'tesoindustria', $declaration->legacy_id, "Corrige la declaración '{$named}', que no es de este contribuyente y año: queda para revisión sin enlazar.");
                }

                $declaration->forceFill([
                    'version' => $index + 1,
                    'replaces_id' => $replaces?->id,
                    'status' => $declaration->is($latest) ? DeclarationStatus::FILED : DeclarationStatus::SUPERSEDED,
                    'in_force_key' => null,
                ])->save();
            }

            $latest?->forceFill(['in_force_key' => $latest->returnKey()])->save();
        }
    }

    /**
     * Lines 8 to 40 from `tesoindustria_det` and `tesoindustria_gra`.
     *
     * @return array<int, Money>
     */
    private function annualLines(object $detail, ?object $base): array
    {
        $lines = array_fill_keys(array_map(fn (FormLine $line) => $line->value, FormLine::cases()), MoneyFactory::zero());

        foreach (range(8, 19) as $line) {
            $column = sprintf('formulario_id%02d', $line);
            $lines[$line] = $this->money($base->{$column} ?? 0);
        }

        $map = [
            20 => 'industria', 21 => 'avisos', 22 => 'formulario_id22', 23 => 'bomberil', 24 => 'formulario_id24', 25 => 'formulario_id25',
            26 => 'formulario_id26', 27 => 'retenciones', 28 => 'formulario_id28', 29 => 'antivigant', 30 => 'antivigact', 31 => 'sanciones',
            32 => 'formulario_id32', 36 => 'formulario_id36', 37 => 'formulario_id37', 38 => 'formulario_id38', 39 => 'formulario_id39', 40 => 'totalpagar',
        ];

        foreach ($map as $line => $column) {
            $lines[$line] = $this->money($detail->{$column} ?? 0);
        }

        if ($lines[25]->isZero()) {
            $lines[25] = $lines[20]->add($lines[21])->add($lines[22])->add($lines[23])->add($lines[24]);
        }

        // Financiero stores 33 and 35 as the signed balance and 34 as a negative number.
        $balance = $this->money($detail->valortotal ?? 0);
        $lines[33] = $balance->isNegative() ? MoneyFactory::zero() : $balance;
        $lines[35] = $lines[33];
        $lines[34] = $this->money($detail->saldofavor ?? 0)->absolute();

        if ($lines[38]->isZero() && ! $lines[40]->isZero()) {
            $lines[38] = $lines[40]->subtract($lines[39]);
        }

        return $lines;
    }

    /**
     * How an imported declaration is booked, by Financiero's concept codes,
     * so the ledger can open it and a later correction can adjust it.
     *
     * @param  array<int, Money>  $lines
     * @return list<PostingComponent>
     */
    private function annualComponents(array $lines, object $detail): array
    {
        $line = fn (int $number) => FormLine::from($number);
        $components = [
            new PostingComponent($line(20), '04', LedgerConcept::ICA, $lines[20], 'Impuesto de industria y comercio'),
            new PostingComponent($line(21), '05', LedgerConcept::ICA, $lines[21], 'Avisos y tableros'),
            new PostingComponent($line(22), null, LedgerConcept::ICA, $lines[22], $line(22)->label()),
            new PostingComponent($line(23), '06', LedgerConcept::ICA, $lines[23], 'Sobretasa bomberil'),
            new PostingComponent($line(24), null, LedgerConcept::ICA, $lines[24], $line(24)->label()),
        ];

        foreach ([26, 27, 28, 29, 32] as $credit) {
            $components[] = new PostingComponent($line($credit), $line($credit)->defaultFinancieroCode(), LedgerConcept::ICA, $lines[$credit]->negative(), $line($credit)->label());
        }

        $components[] = new PostingComponent($line(30), 'P12', LedgerConcept::ICA, $lines[30], $line(30)->label());
        $components[] = new PostingComponent($line(31), '00', LedgerConcept::ICA_SANCTION, $lines[31], 'Sanciones');

        $components = [...$components, ...$this->parts($lines[36], $detail, ['formulario_id36a' => ['P14', '04'], 'formulario_id36b' => ['P15', '05'], 'formulario_id36c' => ['P10', '06']], FormLine::DISCOUNT, LedgerConcept::ICA, -1)];
        $components = [...$components, ...$this->parts($lines[37], $detail, ['formulario_id37a' => ['P16', '04'], 'formulario_id37b' => ['P17', '05'], 'formulario_id37c' => ['P04', '06']], FormLine::INTEREST, LedgerConcept::ICA_INTEREST, 1)];
        $components[] = new PostingComponent($line(39), '04', LedgerConcept::ICA, $lines[39], $line(39)->label());

        return array_values(array_filter($components, fn (PostingComponent $component) => ! $component->amount->isZero()));
    }

    /**
     * Lines 36 and 37 split by tax (a, b, c) as Financiero stored them; the
     * whole line on the first when the parts are missing.
     *
     * @param  array<string, array{0: string, 1: string}>  $columns  column => [code, applies to]
     * @return list<PostingComponent>
     */
    private function parts(Money $total, object $detail, array $columns, FormLine $line, LedgerConcept $concept, int $sign): array
    {
        if ($total->isZero()) {
            return [];
        }

        $parts = [];
        $sum = MoneyFactory::zero();

        foreach ($columns as $column => [$code, $appliesTo]) {
            $amount = $this->money($detail->{$column} ?? 0);
            $sum = $sum->add($amount);
            $parts[] = new PostingComponent($line, $code, $concept, $sign < 0 ? $amount->negative() : $amount, $line->label(), $appliesTo);
        }

        if (! $sum->equals($total)) {
            [$code, $appliesTo] = reset($columns);

            return [new PostingComponent($line, $code, $concept, $sign < 0 ? $total->negative() : $total, $line->label(), $appliesTo)];
        }

        return array_values(array_filter($parts, fn (PostingComponent $part) => ! $part->amount->isZero()));
    }

    /**
     * The party with this number: AMS's, or a copy of Financiero's tercero
     * from the source database (linked to it), or, when Financiero has none,
     * a local party that staff must complete.
     */
    private function party(string $identification, string $fallbackName, string $section, string $entity, string|int|null $legacyId): ?Party
    {
        $number = IdentificationNumber::normalize($identification);

        if ($number === '') {
            $this->report->warn($section, $entity, $legacyId, 'Sin número de identificación; no se importa.');

            return null;
        }

        if (array_key_exists($number, $this->parties)) {
            return $this->parties[$number];
        }

        $party = Party::query()->where('identification_number', $number)->first();

        if ($party === null) {
            $row = $this->table('terceros')->where('cedulanit', $identification)->first() ?? $this->table('terceros')->where('cedulanit', $number)->first();

            if ($row !== null) {
                $party = $this->writer->copy(new Party, $this->tercero($row, $number));
                $this->report->count($section, 'parties_from_terceros');
            } else {
                // Colombian NITs of companies are nine digits starting with 8 or 9.
                $legal = strlen($number) === 9 && in_array($number[0], ['8', '9'], true);
                $party = $this->writer->saveLocal([
                    'identification_type' => $legal ? IdType::NIT : IdType::CC,
                    'identification_number' => $number,
                    'person_type' => $legal ? PersonType::Legal : PersonType::Natural,
                    'name' => trim($fallbackName) !== '' ? trim($fallbackName) : $number,
                    'is_taxpayer' => true,
                ]);
                $this->report->warn($section, $entity, $legacyId, "El tercero {$number} no está en terceros: se creó en AMS sin datos de contacto.");
            }
        }

        return $this->parties[$number] = $party;
    }

    /**
     * The registered taxpayer with this number; with a date, a person that
     * filed without registering is registered as of that date.
     */
    private function taxpayerFor(string $identification, ?string $createWithDate = null, string $section = 'registry', string|int|null $legacyId = null): ?Taxpayer
    {
        $number = IdentificationNumber::normalize($identification);

        if (array_key_exists($number, $this->taxpayers) && $this->taxpayers[$number] !== null) {
            return $this->taxpayers[$number];
        }

        $taxpayer = Taxpayer::query()->whereHas('party', fn ($query) => $query->where('identification_number', $number))->first();

        if ($taxpayer === null && $createWithDate !== null) {
            $party = $this->party($identification, '', $section, 'tercero', $legacyId);

            if ($party === null) {
                return null;
            }

            $taxpayer = Taxpayer::query()->firstOrCreate(['legacy_id' => 'ter:'.$number], [
                'party_id' => $party->id,
                'regime' => TaxpayerRegime::ORDINARY,
                'status' => TaxpayerStatus::ACTIVE,
                'registered_on' => $this->date($createWithDate) ?? LocalDate::today(),
            ]);
            $this->report->warn($section, 'tercero', $legacyId, "{$number} declaró sin estar inscrito: se inscribió con la fecha de su primera declaración.");
        }

        return $this->taxpayers[$number] = $taxpayer;
    }

    private function profile(Taxpayer $taxpayer, int $establishments = 1): TaxpayerProfile
    {
        $taxpayer->loadMissing('party');

        return new TaxpayerProfile($taxpayer->regime->value, $taxpayer->party->person_type->value, $establishments, false, $taxpayer->party->identification_number);
    }

    /**
     * A source `terceros` row in the shape Financiero's API answers.
     *
     * @return array<string, mixed>
     */
    private function tercero(object $row, string $number): array
    {
        $text = fn (string $column): ?string => trim((string) ($row->{$column} ?? '')) === '' ? null : trim((string) $row->{$column});
        $legal = (int) ($row->persona ?? 0) === 1;
        $names = $legal && $text('razonsocial') !== null
            ? $text('razonsocial')
            : implode(' ', array_filter([$text('nombre1'), $text('nombre2'), $text('apellido1'), $text('apellido2'), $text('razonsocial')]));

        return [
            'financiero_id' => $row->id_tercero ?? null,
            'identification_number' => $number,
            'document_type' => $text('tipodoc'),
            'verification_digit' => $text('codver'),
            'person_type' => $legal ? 'legal' : 'natural',
            'name' => $names !== '' ? $names : $number,
            'first_name' => $text('nombre1'),
            'middle_name' => $text('nombre2'),
            'first_surname' => $text('apellido1'),
            'second_surname' => $text('apellido2'),
            'business_name' => $text('razonsocial'),
            'address' => $text('direccion'),
            'phone' => $text('telefono'),
            'mobile_phone' => $text('celular'),
            'email' => $text('email'),
            'department_code' => $text('depto'),
            'municipality_code' => $text('mnpio'),
            'tax_regime' => $text('regimen'),
            'is_taxpayer' => in_array($text('contribuyente'), ['1', 'S'], true),
            'is_active' => ($text('estado') ?? 'S') === 'S',
        ];
    }

    private function nameOf(string $identification): string
    {
        $number = IdentificationNumber::normalize($identification);
        $party = Party::query()->where('identification_number', $number)->first();

        if ($party !== null) {
            return $party->name;
        }

        $row = $this->table('terceros')->where('cedulanit', $identification)->first();

        return $row === null ? $number : (string) $this->tercero($row, $number)['name'];
    }

    /**
     * `tesoindustria_det` rows by declaration number, the active row first.
     *
     * @return Collection<string, object>
     */
    private function detailRows(): Collection
    {
        return $this->table('tesoindustria_det')
            ->orderByRaw("CASE WHEN estado = 'S' THEN 0 ELSE 1 END")
            ->get()
            ->groupBy(fn (object $row) => (string) $this->legacyNumber($row->id_industria))
            ->map(fn (Collection $rows) => $rows->first());
    }

    /**
     * The active ICA cash receipts (`tipo` 2), for declarations of any form.
     *
     * @return Collection<int, object>
     */
    private function receiptRows(): Collection
    {
        if (! $this->hasTable('tesoreciboscaja')) {
            return collect();
        }

        return $this->table('tesoreciboscaja')->where('tipo', '2')->where('estado', 'S')->orderBy('fecha')->orderBy('id_recibos')->get();
    }

    /**
     * @return array<string, true> declaration numbers reversed by a 401 row
     */
    private function voidedIds(): array
    {
        return $this->table('tesoindustria')->where('tipo_mov', '401')->pluck('id_industria')->mapWithKeys(fn ($id) => [(string) $this->legacyNumber($id) => true])->all();
    }

    /**
     * @param  array<string, true>  $voided
     */
    private function isVoided(object $row, array $voided): bool
    {
        return in_array($row->estado, ['N', 'R'], true) || isset($voided[(string) $this->legacyNumber($row->id_industria)]);
    }

    private function paidOnReturn(Declaration $declaration): Money
    {
        $versions = Declaration::query()->where('taxpayer_id', $declaration->taxpayer_id)->where('form_type', $declaration->form_type)->where('fiscal_year', $declaration->fiscal_year)->where('period', $declaration->period)->pluck('id');

        return PaymentSlip::query()->whereIn('declaration_id', $versions)->where('status', PaymentSlipStatus::PAID)->get(['total'])
            ->reduce(fn (Money $carry, PaymentSlip $slip) => $carry->add($slip->total), MoneyFactory::zero());
    }

    private function conceptPercentage(string $concept): ?string
    {
        if (! $this->hasTable('tesoingresos_ica_det')) {
            return null;
        }

        // Parenthesized, unlike the legacy screen (`OR codigo='04' AND vigencia=…`).
        $value = $this->table('tesoingresos_ica_det')
            ->where('concepto', $concept)
            ->where(fn ($query) => $query->where('codigo', '04')->orWhere('codigo', '01'))
            ->orderByDesc('vigencia')
            ->value('porcentaje');

        return $value === null || (float) $value === 0.0 ? null : (string) $value;
    }

    private function withholdingPeriod(object $row): int
    {
        $months = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12];
        $text = mb_strtolower(trim((string) ($row->mes ?? '')));

        if (preg_match('/^\d{1,2}/', $text, $match) === 1 && (int) $match[0] >= 1 && (int) $match[0] <= 12) {
            return (int) $match[0];
        }

        foreach ($months as $name => $month) {
            if (str_contains($text, $name)) {
                return $month;
            }
        }

        return (int) CarbonImmutable::parse($this->date($row->fecha) ?? LocalDate::today())->month;
    }

    private function activityTypeForSection(string $section): ActivityType
    {
        return match (strtoupper(trim($section))) {
            'B', 'C', 'D', 'E', 'F' => ActivityType::INDUSTRIAL,
            'G' => ActivityType::COMMERCIAL,
            default => ActivityType::SERVICES,
        };
    }

    private function legacyNumber(mixed $value): int
    {
        return (int) round((float) $value);
    }

    private function money(mixed $value): Money
    {
        return MoneyFactory::fromDecimalString(number_format((float) $value, 2, '.', ''));
    }

    private function date(mixed $value): ?string
    {
        $text = trim((string) $value);

        if ($text === '' || str_starts_with($text, '0000')) {
            return null;
        }

        try {
            return CarbonImmutable::parse($text)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The instant a day of Financiero begins, which AMS shows as that day.
     */
    private function startOf(mixed $value): ?CarbonInterface
    {
        $day = $this->date($value);

        return $day === null ? null : LocalDate::startOfDay($day);
    }

    private function table(string $table): Builder
    {
        return $this->source->table($table);
    }

    private function hasTable(string $table): bool
    {
        return $this->source->getSchemaBuilder()->hasTable($table);
    }
}
