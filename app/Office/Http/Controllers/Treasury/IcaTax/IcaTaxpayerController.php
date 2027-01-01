<?php

namespace App\Office\Http\Controllers\Treasury\IcaTax;

use App\Http\Controllers\Controller;
use App\Office\Enums\Parties\PersonType;
use App\Office\Enums\Treasury\IcaTax\TaxpayerRegime;
use App\Office\Enums\Treasury\IcaTax\TaxpayerStatus;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Models\Treasury\IcaTax\Establishment;
use App\Office\Models\Treasury\IcaTax\EstablishmentActivity;
use App\Office\Models\Treasury\IcaTax\Representation;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\FinancieroTerceros;
use App\Office\Services\Parties\IdentificationNumber;
use App\Office\Services\Parties\TerceroMapper;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\TaxpayerRegistration;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The ICA register (RIT): who is registered, their establishments and
 * activities. The person or company is a party, kept in Financiero's
 * terceros: registering writes it there through `PartyWriter`, so it needs a
 * Financiero that shares them.
 */
class IcaTaxpayerController extends Controller
{
    private const array IDENTIFICATION_TYPES = TaxpayerRegistration::IDENTIFICATION_TYPES;

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TaxpayerStatus::class)],
        ]);

        $taxpayers = Taxpayer::query()
            ->with('party')
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('registration_number', 'like', trim($search).'%')
                ->orWhere('commercial_name', 'like', '%'.trim($search).'%')
                ->orWhereHas('party', fn (Builder $query) => $query->where('identification_number', 'like', trim($search).'%')->orWhere('name', 'like', '%'.trim($search).'%'))))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Taxpayer $taxpayer) => $this->row($taxpayer));

        return Inertia::render('treasury/ica-tax/taxpayers/Index', [
            'taxpayers' => $taxpayers,
            'filters' => $filters,
            'statuses' => array_map(fn (TaxpayerStatus $status) => ['value' => $status->value, 'label' => $status->label()], TaxpayerStatus::cases()),
            'regimes' => array_map(fn (TaxpayerRegime $regime) => ['value' => $regime->value, 'label' => $regime->label()], TaxpayerRegime::cases()),
            'activities' => EconomicActivity::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'identificationTypes' => array_map(fn (string $value, string $label) => ['value' => $value, 'label' => $label], array_keys(self::IDENTIFICATION_TYPES), self::IDENTIFICATION_TYPES),
            'personTypes' => array_map(fn (PersonType $type) => ['value' => $type->value, 'label' => $type->label()], PersonType::cases()),
        ]);
    }

    /**
     * What the register form starts from for an identification number: the
     * party AMS has, or the third party Financiero has (when the entity's
     * Financiero shares them), and whether it is already registered.
     * Financiero's copy wins for a party it has.
     */
    public function lookup(Request $request, FinancieroTerceros $terceros): JsonResponse
    {
        $data = $request->validate(['identification_number' => ['required', 'string', 'max:20']]);
        $number = IdentificationNumber::normalize($data['identification_number']);
        $party = Party::query()->where('identification_number', $number)->first();
        $taxpayer = $party === null ? null : Taxpayer::query()->where('party_id', $party->id)->first();
        $fields = $party === null ? null : TerceroMapper::shared($party);
        $source = $party === null ? null : 'ams';

        if (($party === null || ! $party->isLinkedToFinanciero()) && $terceros->isAvailable()) {
            try {
                $found = $terceros->records([$number])[0] ?? null;
            } catch (BridgeException|RequestException|ConnectionException) {
                $found = null;
            }

            if ($found !== null) {
                $fields = TerceroMapper::toParty($found, $party?->identification_type);
                $source = 'financiero';
            }
        }

        return response()->json([
            'identification_number' => $number,
            'source' => $source,
            'registered_taxpayer_id' => $taxpayer?->id,
            'party' => $fields === null ? null : $this->partyForm($fields),
        ]);
    }

    /**
     * Registers a taxpayer with its main establishment and activities. Its
     * party is written through `PartyWriter`, so Financiero's `terceros` has
     * it with what its rules require (names, address, department and
     * municipality, e-mail, regime): a new party needs them all; for one AMS
     * already has, the fields typed here replace the stored ones.
     */
    public function store(Request $request, TaxpayerRegistration $registration): RedirectResponse
    {
        IcaFilingService::assertAvailable();

        $party = TaxpayerRegistration::existingParty((string) $request->input('identification_number'));
        $isLegal = $request->input('party.person_type') === PersonType::Legal->value;
        $data = $request->validate(TaxpayerRegistration::rules($party === null, $isLegal), [], TaxpayerRegistration::attributes());

        if (TaxpayerRegistration::isRegistered($data['identification_number'])) {
            return back()->withErrors(['identification_number' => 'Ese tercero ya está inscrito en industria y comercio.']);
        }

        $taxpayer = $registration->register($data, $request->user('office')?->identification_number);

        return to_route('office.treasury.ica_taxpayers.show', $taxpayer)
            ->with('office.success', 'Contribuyente inscrito.');
    }

    public function show(Taxpayer $taxpayer): Response
    {
        $taxpayer->load(['party', 'establishments.activities.activity', 'declarations' => fn ($query) => $query->latest(), 'representations.counterUser']);

        return Inertia::render('treasury/ica-tax/taxpayers/Show', [
            'taxpayer' => [
                ...$this->row($taxpayer),
                'is_withholding_agent' => $taxpayer->is_withholding_agent,
                'is_self_withholder' => $taxpayer->is_self_withholder,
                'is_large_taxpayer' => $taxpayer->is_large_taxpayer,
                'cancelled_on' => $taxpayer->cancelled_on?->toDateString(),
                'establishments' => $taxpayer->establishments->map(fn (Establishment $establishment) => [
                    'id' => $establishment->id,
                    'name' => $establishment->name,
                    'address' => $establishment->address,
                    'has_signs' => $establishment->has_signs,
                    'is_main' => $establishment->is_main,
                    'opened_on' => $establishment->opened_on?->toDateString(),
                    'closed_on' => $establishment->closed_on?->toDateString(),
                    'activities' => $establishment->activities->map(fn (EstablishmentActivity $activity) => [
                        'code' => $activity->activity->code,
                        'name' => $activity->activity->name,
                        'is_primary' => $activity->is_primary,
                    ]),
                ]),
                'declarations' => $taxpayer->declarations->map(fn (Declaration $declaration) => [
                    'id' => $declaration->id,
                    'number' => $declaration->number,
                    'version' => $declaration->version,
                    'form_type' => $declaration->form_type->label(),
                    'fiscal_year' => $declaration->fiscal_year,
                    'period' => $declaration->period,
                    'status_label' => $declaration->status->label(),
                    'total_payable' => MoneyFactory::toDecimalString($declaration->total_payable),
                ]),
                'representations' => $taxpayer->representations->sortByDesc('approved_at')->values()->map(fn (Representation $representation) => [
                    'id' => $representation->id,
                    'name' => $representation->counterUser->name,
                    'email' => $representation->counterUser->email,
                    'role' => $representation->role->label(),
                    'verified_by' => $representation->verified_by_method === 'access_code' ? 'Código de acceso' : 'Solicitud aprobada',
                    'approved_at' => $representation->approved_at === null ? null : LocalDate::of($representation->approved_at),
                    'revoked_at' => $representation->revoked_at === null ? null : LocalDate::of($representation->revoked_at),
                ]),
            ],
            'statuses' => array_map(fn (TaxpayerStatus $status) => ['value' => $status->value, 'label' => $status->label()], TaxpayerStatus::cases()),
            'regimes' => array_map(fn (TaxpayerRegime $regime) => ['value' => $regime->value, 'label' => $regime->label()], TaxpayerRegime::cases()),
        ]);
    }

    public function update(Request $request, Taxpayer $taxpayer): RedirectResponse
    {
        $data = $request->validate([
            'registration_number' => ['nullable', 'string', 'max:50', Rule::unique('ica_tax_taxpayers', 'registration_number')->ignore($taxpayer->id)],
            'commercial_name' => ['nullable', 'string', 'max:255'],
            'regime' => ['required', Rule::enum(TaxpayerRegime::class)],
            'status' => ['required', Rule::enum(TaxpayerStatus::class)],
            'is_withholding_agent' => ['boolean'],
            'is_self_withholder' => ['boolean'],
            'is_large_taxpayer' => ['boolean'],
            'cancelled_on' => ['nullable', 'date', 'before_or_equal:'.LocalDate::today(), Rule::requiredIf($request->input('status') === TaxpayerStatus::CANCELLED->value)],
        ], [], ['cancelled_on' => 'fecha de cancelación', 'regime' => 'régimen', 'status' => 'estado']);

        $taxpayer->update($data);

        return back()->with('office.success', 'Contribuyente actualizado.');
    }

    /**
     * A party's shared fields as the register form takes them.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, string|null>
     */
    private function partyForm(array $fields): array
    {
        $form = [];

        foreach (['identification_type', 'person_type', 'name', 'business_name', 'first_name', 'middle_name', 'first_surname', 'second_surname', 'address', 'email', 'phone', 'mobile_phone', 'department_code', 'municipality_code', 'tax_regime'] as $key) {
            $value = $fields[$key] ?? null;
            $form[$key] = $value instanceof BackedEnum ? (string) $value->value : ($value === null ? null : (string) $value);
        }

        return $form;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Taxpayer $taxpayer): array
    {
        return [
            'id' => $taxpayer->id,
            'identification_number' => $taxpayer->party->identification_number,
            'name' => $taxpayer->party->name,
            'commercial_name' => $taxpayer->commercial_name,
            'registration_number' => $taxpayer->registration_number,
            'regime' => $taxpayer->regime->value,
            'regime_label' => $taxpayer->regime->label(),
            'status' => $taxpayer->status->value,
            'status_label' => $taxpayer->status->label(),
            'registered_on' => $taxpayer->registered_on?->toDateString(),
        ];
    }
}
