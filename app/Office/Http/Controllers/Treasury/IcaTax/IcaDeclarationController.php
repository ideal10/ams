<?php

namespace App\Office\Http\Controllers\Treasury\IcaTax;

use App\Http\Controllers\Controller;
use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationResult;
use App\Office\Calculators\Treasury\IcaTax\LineResult;
use App\Office\Calculators\Treasury\IcaTax\WithholdingInput;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\TaxpayerStatus;
use App\Office\Http\Requests\Treasury\IcaTax\SaveDeclarationRequest;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\DeclarationLine;
use App\Office\Models\Treasury\IcaTax\DeclarationSanction;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Models\Treasury\IcaTax\WithholdingDetail;
use App\Office\Services\Treasury\IcaTax\IcaDocuments;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Staff filing of ICA returns: the dense entry page with a live preview,
 * drafts, filing, corrections and voids.
 */
class IcaDeclarationController extends Controller
{
    public function __construct(private IcaFilingService $filings) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'identification' => ['nullable', 'string', 'max:50'],
            'fiscal_year' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(DeclarationStatus::class)],
        ]);

        $declarations = Declaration::query()
            ->with('taxpayer.party')
            ->when($filters['identification'] ?? null, fn (Builder $query, string $identification) => $query->where('taxpayer_identification', 'like', trim($identification).'%'))
            ->when($filters['fiscal_year'] ?? null, fn (Builder $query, int $year) => $query->where('fiscal_year', $year))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Declaration $declaration) => $this->row($declaration));

        return Inertia::render('treasury/ica-tax/declarations/Index', [
            'declarations' => $declarations,
            'filters' => $filters,
            'statuses' => $this->options(DeclarationStatus::cases()),
        ]);
    }

    public function create(Request $request): Response
    {
        $taxpayer = $request->filled('taxpayer') ? Taxpayer::query()->with('party')->find($request->string('taxpayer')) : null;

        return Inertia::render('treasury/ica-tax/declarations/Form', [
            'declaration' => null,
            'taxpayer' => $taxpayer === null ? null : $this->taxpayer($taxpayer),
            ...$this->formOptions(),
        ]);
    }

    public function store(SaveDeclarationRequest $request): RedirectResponse
    {
        $taxpayer = Taxpayer::query()->findOrFail($request->validated('taxpayer_id'));
        $year = (int) $request->validated('fiscal_year');

        $declaration = $this->filings->draft(
            $taxpayer,
            FormType::from($request->validated('form_type')),
            $year,
            $request->validated('period'),
            $request->activityType(),
            $request->toInput($this->filings->profileFor($taxpayer), $year),
            $request->installments(),
        );

        return to_route('office.treasury.ica_declarations.show', $declaration)
            ->with('office.success', 'Borrador de la declaración guardado.');
    }

    /**
     * Works the form out without saving it, for the entry page's live totals.
     */
    public function preview(SaveDeclarationRequest $request): JsonResponse
    {
        $taxpayer = Taxpayer::query()->findOrFail($request->validated('taxpayer_id'));
        $year = (int) $request->validated('fiscal_year');
        $formType = FormType::from($request->validated('form_type'));
        $period = $request->validated('period');
        $replaces = Declaration::query()->where('in_force_key', implode(':', [$taxpayer->id, $formType->value, $year, $period ?? 0]))->first();

        $result = $this->filings->preview($taxpayer, $formType, $year, $period, $request->toInput($this->filings->profileFor($taxpayer), $year), $replaces);

        return response()->json($this->result($result));
    }

    public function show(Declaration $declaration, PaymentSlipService $slips): Response
    {
        $declaration->load(['taxpayer.party', 'lines', 'activities', 'sanctions', 'paymentSlips', 'filer', 'replaces', 'replacement', 'withholdingDetails']);
        $input = DeclarationInput::fromArray($declaration->inputs ?? []);

        return Inertia::render('treasury/ica-tax/declarations/Show', [
            'declaration' => [
                ...$this->row($declaration),
                'activity_type' => $declaration->activity_type->label(),
                'calculation_mode' => $declaration->calculation_mode->label(),
                'interest_mode' => $declaration->interest_mode->label(),
                'installments' => $declaration->installments,
                'due_on' => $declaration->due_on?->toDateString(),
                'filed_at' => $declaration->filed_at === null ? null : LocalDate::at($declaration->filed_at)->toDateTimeString(),
                'filed_by' => $declaration->filer?->name,
                'voided_at' => $declaration->voided_at === null ? null : LocalDate::at($declaration->voided_at)->toDateTimeString(),
                'void_reason' => $declaration->void_reason,
                'is_draft' => $declaration->status->isEditable(),
                'is_in_force' => $declaration->in_force_key !== null,
                'replaces' => $declaration->replaces === null ? null : ['id' => $declaration->replaces->id, 'number' => $declaration->replaces->number],
                'replacement' => $declaration->replacement === null ? null : ['id' => $declaration->replacement->id, 'version' => $declaration->replacement->version],
                'lines' => $declaration->lines->map(fn (DeclarationLine $line) => [
                    'line' => $line->line->value,
                    'label' => $declaration->form_type->lineLabel($line->line),
                    'calculated_amount' => MoneyFactory::toDecimalString($line->calculated_amount),
                    'amount' => MoneyFactory::toDecimalString($line->amount),
                    'is_override' => $line->is_override,
                    'override_reason' => $line->override_reason,
                    'explanation' => $line->explanation,
                ]),
                'withholdings' => $declaration->withholdingDetails->map(fn (WithholdingDetail $row) => [
                    'identification' => $row->identification,
                    'name' => $row->name,
                    'base' => $row->base === null ? null : MoneyFactory::toDecimalString($row->base),
                    'rate_per_mil' => $row->rate_per_mil,
                    'amount' => MoneyFactory::toDecimalString($row->amount),
                ]),
                'edited_prefills' => collect($input->editedPrefills())->map(fn (array $edited, int $line) => [
                    'line' => $line,
                    'label' => FormLine::from($line)->label(),
                    'found' => MoneyFactory::toDecimalString($edited['found']),
                    'declared' => MoneyFactory::toDecimalString($edited['declared']),
                ])->values(),
                'sanctions' => $declaration->sanctions->map(fn (DeclarationSanction $sanction) => [
                    'kind' => $sanction->kind->label(),
                    'amount' => MoneyFactory::toDecimalString($sanction->amount),
                    'explanation' => $sanction->explanation,
                ]),
                'payment_slips' => $declaration->paymentSlips->sortByDesc('number')->values()->map(fn (PaymentSlip $slip) => [
                    'id' => $slip->id,
                    'number' => $slip->number,
                    'installment' => $slip->installment,
                    'status' => $slip->status->value,
                    'status_label' => $slip->status->label(),
                    'capital' => MoneyFactory::toDecimalString($slip->capital),
                    'interest' => MoneyFactory::toDecimalString($slip->interest),
                    'total' => MoneyFactory::toDecimalString($slip->total),
                    'expires_on' => $slip->expires_on->toDateString(),
                    'paid_at' => $slip->paid_at?->toDateString(),
                    'can_undo_payment' => $slips->canUndoPayment($slip),
                ]),
            ],
            'outstanding' => $declaration->in_force_key === null
                ? null
                : MoneyFactory::toDecimalString(array_reduce($slips->outstanding($declaration), fn ($carry, $entry) => $carry->add($entry->amount), MoneyFactory::zero())),
        ]);
    }

    public function edit(Declaration $declaration): Response|RedirectResponse
    {
        if (! $declaration->status->isEditable()) {
            return to_route('office.treasury.ica_declarations.show', $declaration);
        }

        $declaration->load('taxpayer.party', 'activities');
        $input = DeclarationInput::fromArray($declaration->inputs ?? []);

        return Inertia::render('treasury/ica-tax/declarations/Form', [
            'declaration' => [
                'id' => $declaration->id,
                'form_type' => $declaration->form_type->value,
                'fiscal_year' => $declaration->fiscal_year,
                'period' => $declaration->period,
                'version' => $declaration->version,
                'activity_type' => $declaration->activity_type->value,
                'calculation_mode' => $declaration->calculation_mode->value,
                'installments' => $declaration->installments,
                'filed_on' => $input->filedOn->toDateString(),
                'paid_on' => $input->paidOn?->toDateString(),
                'amounts' => array_map(fn ($amount) => MoneyFactory::toDecimalString($amount), $input->amounts),
                'manual_amounts' => array_map(fn ($amount) => MoneyFactory::toDecimalString($amount), $input->manualAmounts),
                'activities' => array_map(fn ($activity) => ['economic_activity_id' => $activity->economicActivityId, 'income' => MoneyFactory::toDecimalString($activity->income)], $input->activities),
                'financial_units' => $input->financialUnits,
                'overrides' => array_map(fn (array $override) => ['amount' => MoneyFactory::toDecimalString($override['amount']), 'reason' => $override['reason']], $input->overrides),
                'discount_percentage' => $input->discountPercentage,
                'interest_percentage' => $input->interestPercentage,
                'withholdings' => array_map(fn (WithholdingInput $row) => $row->toArray(), $input->withholdings),
            ],
            'taxpayer' => $this->taxpayer($declaration->taxpayer),
            ...$this->formOptions(),
        ]);
    }

    public function update(SaveDeclarationRequest $request, Declaration $declaration): RedirectResponse
    {
        $this->filings->update(
            $declaration,
            $request->activityType(),
            $request->toInput($this->filings->profileFor($declaration->taxpayer), $declaration->fiscal_year),
            $request->installments(),
        );

        return to_route('office.treasury.ica_declarations.show', $declaration)
            ->with('office.success', 'Borrador actualizado.');
    }

    public function file(Request $request, Declaration $declaration): RedirectResponse
    {
        $data = $request->validate(['filed_on' => ['nullable', 'date', 'before_or_equal:'.LocalDate::today()]]);

        $declaration = $this->filings->file($declaration, $request->user('office')?->id, isset($data['filed_on']) ? now()->parse($data['filed_on']) : null);

        return to_route('office.treasury.ica_declarations.show', $declaration)
            ->with('office.success', "Declaración presentada con el número {$declaration->number}.");
    }

    public function correct(Declaration $declaration): RedirectResponse
    {
        $draft = $this->filings->correct($declaration);

        return to_route('office.treasury.ica_declarations.edit', $draft)
            ->with('office.success', 'Corrección iniciada: ajuste los valores y preséntela.');
    }

    public function annul(Request $request, Declaration $declaration): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'motivo']);

        $this->filings->void($declaration, $data['reason'], $request->user('office')?->id);

        return to_route('office.treasury.ica_declarations.show', $declaration)
            ->with('office.success', 'Declaración anulada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Declaration $declaration): array
    {
        return [
            'id' => $declaration->id,
            'number' => $declaration->number,
            'version' => $declaration->version,
            'form_type' => $declaration->form_type->label(),
            'fiscal_year' => $declaration->fiscal_year,
            'period' => $declaration->period,
            'status' => $declaration->status->value,
            'status_label' => $declaration->status->label(),
            'taxpayer_id' => $declaration->taxpayer_id,
            'taxpayer_identification' => $declaration->taxpayer_identification,
            'taxpayer_name' => $declaration->taxpayer_name,
            'filed_on' => $declaration->filed_on?->toDateString(),
            'total_payable' => MoneyFactory::toDecimalString($declaration->total_payable),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function taxpayer(Taxpayer $taxpayer): array
    {
        return [
            'id' => $taxpayer->id,
            'identification_number' => $taxpayer->party->identification_number,
            'name' => $taxpayer->party->name,
            'registration_number' => $taxpayer->registration_number,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'taxpayers' => Taxpayer::query()->with('party')->where('status', TaxpayerStatus::ACTIVE)->limit(500)->get()->map(fn (Taxpayer $taxpayer) => $this->taxpayer($taxpayer)),
            'activities' => EconomicActivity::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])->map(fn (EconomicActivity $activity) => ['id' => $activity->id, 'code' => $activity->code, 'name' => $activity->name]),
            'formTypes' => $this->options(FormType::fileable()),
            'withholdingLines' => array_map(fn (FormLine $line) => $line->value, FormType::WITHHOLDING->lines() ?? []),
            'activityTypes' => $this->options(ActivityType::cases()),
            'calculationModes' => $this->options(CalculationMode::cases()),
            'lines' => array_map(fn (FormLine $line) => [
                'line' => $line->value,
                'label' => $line->label(),
                'input' => in_array($line, FormLine::inputs(), true),
                'concept' => in_array($line, FormLine::conceptLines(), true),
                'overridable' => in_array($line, FormLine::overridable(), true),
            ], FormLine::cases()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function result(DeclarationResult $result): array
    {
        return [
            'lines' => array_values(array_map(fn (LineResult $line) => [
                'line' => $line->line->value,
                'calculated_amount' => MoneyFactory::toDecimalString($line->calculated),
                'amount' => MoneyFactory::toDecimalString($line->amount),
                'explanation' => $line->explanation,
            ], $result->lines)),
            'total' => MoneyFactory::toDecimalString($result->total),
        ];
    }

    public function download(Request $request, Declaration $declaration): HttpResponse
    {
        return app(IcaDocuments::class)->declaration($declaration, $request);
    }

    /**
     * @param  list<\BackedEnum>  $cases
     * @return list<array{value: string|int, label: string}>
     */
    private function options(array $cases): array
    {
        return array_map(fn ($case) => ['value' => $case->value, 'label' => $case->label()], $cases);
    }
}
