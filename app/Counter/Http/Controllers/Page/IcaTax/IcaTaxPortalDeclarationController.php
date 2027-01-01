<?php

namespace App\Counter\Http\Controllers\Page\IcaTax;

use App\Counter\Http\Requests\IcaTax\SaveCounterDeclarationRequest;
use App\Counter\Models\CounterUser;
use App\Http\Controllers\Controller;
use App\Office\Calculators\Treasury\IcaTax\ActivityResult;
use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationResult;
use App\Office\Calculators\Treasury\IcaTax\LineResult;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\DeclarationLine;
use App\Office\Models\Treasury\IcaTax\DeclarationSignature;
use App\Office\Models\Treasury\IcaTax\DueDate;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Models\Treasury\IcaTax\WithholdingDetail;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\IcaPortal;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A taxpayer's ICA returns on the Counter: the guided form, its live
 * totals, signing (which files it), and the payment slip. Only a user who
 * represents the taxpayer reaches any of it; anyone else gets 404.
 */
class IcaTaxPortalDeclarationController extends Controller
{
    public function __construct(
        private IcaPortal $portal,
        private IcaFilingService $filings,
    ) {}

    public function create(Request $request, Taxpayer $taxpayer): Response
    {
        $this->represented($request, $taxpayer);

        return Inertia::render('ica-tax/Form', [
            'taxpayer' => $this->taxpayerRow($taxpayer),
            'declaration' => null,
            ...$this->formOptions($taxpayer),
        ]);
    }

    public function store(SaveCounterDeclarationRequest $request, Taxpayer $taxpayer): RedirectResponse
    {
        $this->represented($request, $taxpayer);
        $year = (int) $request->validated('fiscal_year');

        $declaration = $this->portal->draft(
            $this->user($request),
            $taxpayer,
            FormType::from($request->validated('form_type')),
            $year,
            $request->validated('period'),
            $request->activityType(),
            $request->toInput($this->filings->profileFor($taxpayer), $year),
            $request->installments(),
        );

        return to_route('counter.ica.declarations.show', $declaration)
            ->with('counter.success', 'Borrador guardado. Revíselo y fírmelo para presentarlo.');
    }

    public function preview(SaveCounterDeclarationRequest $request, Taxpayer $taxpayer): JsonResponse
    {
        $this->represented($request, $taxpayer);
        $year = (int) $request->validated('fiscal_year');
        $formType = FormType::from($request->validated('form_type'));
        $period = $request->validated('period');
        $replaces = Declaration::query()->where('in_force_key', implode(':', [$taxpayer->id, $formType->value, $year, $period ?? 0]))->first();

        $result = $this->filings->preview($taxpayer, $formType, $year, $period, $request->toInput($this->filings->profileFor($taxpayer), $year), $replaces);

        return response()->json([
            ...$this->result($result),
            'due_on' => DueDate::resolve($formType, $year, $period, $taxpayer->party->identification_number)?->toDateString(),
        ]);
    }

    public function show(Request $request, Declaration $declaration): Response
    {
        abort_unless($this->portal->canSee($this->user($request), $declaration), 404);
        $declaration->load(['taxpayer.party', 'lines', 'paymentSlips', 'withholdingDetails', 'signatures']);
        $open = $declaration->in_force_key === null ? [] : app(PaymentSlipService::class)->outstanding($declaration);

        return Inertia::render('ica-tax/Declaration', [
            'taxpayer' => $this->taxpayerRow($declaration->taxpayer),
            'declaration' => [
                'id' => $declaration->id,
                'number' => $declaration->number,
                'form_type' => $declaration->form_type->label(),
                'fiscal_year' => $declaration->fiscal_year,
                'period' => $declaration->period,
                'version' => $declaration->version,
                'status' => $declaration->status->value,
                'status_label' => $declaration->status->label(),
                'is_draft' => $declaration->status->isEditable(),
                'can_edit' => $this->portal->canEdit($this->user($request), $declaration),
                'is_in_force' => $declaration->in_force_key !== null,
                'filed_on' => $declaration->filed_on?->toDateString(),
                'total_payable' => MoneyFactory::toDecimalString($declaration->total_payable),
                'lines' => $declaration->lines->map(fn (DeclarationLine $line) => [
                    'line' => $line->line->value,
                    'label' => $declaration->form_type->lineLabel($line->line),
                    'amount' => MoneyFactory::toDecimalString($line->amount),
                ]),
                'withholdings' => $declaration->withholdingDetails->map(fn (WithholdingDetail $row) => [
                    'identification' => $row->identification,
                    'name' => $row->name,
                    'amount' => MoneyFactory::toDecimalString($row->amount),
                ]),
                'signatures' => $declaration->signatures->map(fn (DeclarationSignature $signature) => [
                    'signer_name' => $signature->signer_name,
                    'role' => $signature->role->label(),
                    'signed_at' => LocalDate::at($signature->signed_at)->toDateTimeString(),
                ]),
                'payment_slips' => $declaration->paymentSlips->sortByDesc('created_at')->values()->map(fn (PaymentSlip $slip) => [
                    'id' => $slip->id,
                    'number' => $slip->number,
                    'installment' => $slip->installment,
                    'status' => $slip->status->value,
                    'status_label' => $slip->status->label(),
                    'total' => MoneyFactory::toDecimalString($slip->total),
                    'expires_on' => $slip->expires_on->toDateString(),
                    'paid_at' => $slip->paid_at?->toDateString(),
                    'can_download' => $slip->number !== null,
                ]),
            ],
            'outstanding' => $declaration->in_force_key === null ? null : MoneyFactory::toDecimalString(ImputationAllocator::total($open)),
        ]);
    }

    public function edit(Request $request, Declaration $declaration): Response
    {
        abort_unless($this->portal->canEdit($this->user($request), $declaration), 404);
        $declaration->load(['taxpayer.party', 'activities', 'withholdingDetails']);
        $input = DeclarationInput::fromArray($declaration->inputs ?? []);

        return Inertia::render('ica-tax/Form', [
            'taxpayer' => $this->taxpayerRow($declaration->taxpayer),
            'declaration' => [
                'id' => $declaration->id,
                'form_type' => $declaration->form_type->value,
                'fiscal_year' => $declaration->fiscal_year,
                'period' => $declaration->period,
                'activity_type' => $declaration->activity_type->value,
                'installments' => $declaration->installments,
                'amounts' => collect($input->amounts)->map(fn ($amount) => MoneyFactory::toDecimalString($amount))->all(),
                'activities' => $declaration->activities->map(fn ($activity) => ['economic_activity_id' => $activity->economic_activity_id, 'income' => MoneyFactory::toDecimalString($activity->income)])->values(),
                'withholdings' => $declaration->withholdingDetails->map(fn (WithholdingDetail $row) => ['identification' => $row->identification, 'name' => $row->name, 'amount' => MoneyFactory::toDecimalString($row->amount)])->values(),
            ],
            ...$this->formOptions($declaration->taxpayer),
        ]);
    }

    public function update(SaveCounterDeclarationRequest $request, Declaration $declaration): RedirectResponse
    {
        abort_unless($this->portal->canEdit($this->user($request), $declaration), 404);

        $this->filings->update(
            $declaration,
            $request->activityType(),
            $request->toInput($this->filings->profileFor($declaration->taxpayer), $declaration->fiscal_year),
            $request->installments(),
        );

        return to_route('counter.ica.declarations.show', $declaration)->with('counter.success', 'Borrador actualizado.');
    }

    /**
     * Signs and files the draft. The user types his password and accepts
     * the statement; a wrong password files nothing.
     */
    public function sign(Request $request, Declaration $declaration): RedirectResponse
    {
        abort_unless($this->portal->canEdit($this->user($request), $declaration), 404);
        $data = $request->validate([
            'password' => ['required', 'string', 'max:255'],
            'accept' => ['accepted'],
        ], [], ['password' => 'contraseña', 'accept' => 'declaración de veracidad']);

        $this->portal->sign($declaration, $this->user($request), $data['password'], $request->ip(), $request->userAgent());

        return to_route('counter.ica.declarations.show', $declaration)
            ->with('counter.success', 'Declaración firmada y presentada. Ya puede generar el recibo de pago.');
    }

    /**
     * Issues a payment slip for what the declaration in force still owes,
     * valid until the end of the month (or the year, in December).
     */
    public function issueSlip(Request $request, Declaration $declaration): RedirectResponse
    {
        abort_unless($this->portal->canSee($this->user($request), $declaration), 404);

        $slip = app(PaymentSlipService::class)->issue($declaration, CarbonImmutable::parse(LocalDate::today())->endOfMonth(), null);

        return to_route('counter.ica.declarations.show', $declaration)
            ->with('counter.success', "Recibo de pago n.° {$slip->number} generado.");
    }

    private function represented(Request $request, Taxpayer $taxpayer): void
    {
        abort_if($this->portal->representation($this->user($request), $taxpayer) === null, 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function taxpayerRow(Taxpayer $taxpayer): array
    {
        $taxpayer->loadMissing('party');

        return [
            'id' => $taxpayer->id,
            'identification_number' => $taxpayer->party->identification_number,
            'name' => $taxpayer->party->name,
            'is_withholding_agent' => $taxpayer->is_withholding_agent,
            'is_self_withholder' => $taxpayer->is_self_withholder,
        ];
    }

    /**
     * The forms this taxpayer files, its activities, and the lines it types.
     *
     * @return array<string, mixed>
     */
    private function formOptions(Taxpayer $taxpayer): array
    {
        $taxpayer->loadMissing('party', 'establishments.activities.activity');
        $own = $taxpayer->establishments->flatMap(fn ($establishment) => $establishment->activities->pluck('activity'))->filter()->unique('id');
        $activities = ($own->isEmpty() ? EconomicActivity::query()->where('is_active', true)->orderBy('code')->get() : $own->sortBy('code'))
            ->map(fn (EconomicActivity $activity) => ['id' => $activity->id, 'code' => $activity->code, 'name' => $activity->name])->values();
        $formTypes = array_values(array_filter(FormType::fileable(), fn (FormType $type) => match ($type) {
            FormType::WITHHOLDING => $taxpayer->is_withholding_agent,
            FormType::SELF_WITHHOLDING => $taxpayer->is_self_withholder,
            default => true,
        }));
        $typed = [FormLine::GROSS_INCOME, FormLine::INCOME_OUTSIDE_MUNICIPALITY, FormLine::RETURNS_AND_DISCOUNTS, FormLine::EXPORTS, FormLine::FIXED_ASSET_SALES, FormLine::EXCLUDED_INCOME, FormLine::EXEMPT_INCOME, FormLine::EXEMPTION, FormLine::WITHHOLDINGS, FormLine::SELF_WITHHOLDINGS, FormLine::PRIOR_ADVANCE, FormLine::NEXT_ADVANCE, FormLine::PRIOR_FAVOR_BALANCE, FormLine::VOLUNTARY_PAYMENT];

        return [
            'formTypes' => array_map(fn (FormType $type) => ['value' => $type->value, 'label' => $type->label(), 'is_withholding' => $type->isWithholding()], $formTypes),
            'activityTypes' => array_map(fn (ActivityType $type) => ['value' => $type->value, 'label' => $type->label()], ActivityType::cases()),
            'activities' => $activities,
            'lines' => array_map(fn (FormLine $line) => ['line' => $line->value, 'label' => $line->label()], $typed),
            'sheetLines' => array_map(fn (FormLine $line) => [
                'line' => $line->value,
                'label' => $line->label(),
                'editable' => in_array($line, FormLine::inputs(), true),
            ], FormLine::cases()),
            'taxpayerSheet' => $this->taxpayerSheet($taxpayer),
            'maxYear' => LocalDate::at()->year,
        ];
    }

    /**
     * What section A of the printed form shows about the taxpayer (rows 1 to
     * 7): read-only, from its party and its establishments.
     *
     * @return array<string, mixed>
     */
    private function taxpayerSheet(Taxpayer $taxpayer): array
    {
        $party = $taxpayer->party;

        return [
            'name' => $party->name,
            'identification_type' => mb_strtoupper($party->identification_type->value),
            'identification_number' => $party->identification_number,
            'verification_digit' => $party->verification_digit,
            'person_type' => $party->person_type->label(),
            'address' => $party->address,
            'department_code' => $party->department_code,
            'municipality_code' => $party->municipality_code,
            'phone' => $party->phone ?? $party->mobile_phone,
            'email' => $party->email,
            'establishments' => $taxpayer->establishments->count(),
        ];
    }

    /**
     * The lines as calculated, and what each activity of line 17 yields
     * (in the order sent), so the form can show its rate and tax.
     *
     * @return array<string, mixed>
     */
    private function result(DeclarationResult $result): array
    {
        return [
            'lines' => array_values(array_map(fn (LineResult $line) => [
                'line' => $line->line->value,
                'label' => $line->line->label(),
                'amount' => MoneyFactory::toDecimalString($line->amount),
            ], $result->lines)),
            'activities' => array_map(fn (ActivityResult $activity) => [
                'economic_activity_id' => $activity->input->economicActivityId,
                'rate_per_mil' => $activity->input->ratePerMil,
                'tax' => MoneyFactory::toDecimalString($activity->tax),
            ], $result->activities),
            'total' => MoneyFactory::toDecimalString($result->total),
        ];
    }

    private function user(Request $request): CounterUser
    {
        /** @var CounterUser */
        return $request->user('counter');
    }
}
