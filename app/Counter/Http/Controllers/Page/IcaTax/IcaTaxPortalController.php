<?php

namespace App\Counter\Http\Controllers\Page\IcaTax;

use App\Counter\Models\CounterUser;
use App\Http\Controllers\Controller;
use App\Office\Enums\Parties\PersonType;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FiledVia;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Enums\Treasury\IcaTax\PortalRole;
use App\Office\Enums\Treasury\IcaTax\TaxpayerRegime;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\IcaTax\RegistrationRequest;
use App\Office\Models\Treasury\IcaTax\Representation;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Treasury\IcaTax\IcaPortal;
use App\Office\Services\Treasury\IcaTax\TaxpayerRegistration;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ICA on the Counter: the taxpayers the user acts for, linking one with an
 * access code, a taxpayer's returns and slips, and asking to register a
 * new taxpayer. Every taxpayer page checks the user's representation and
 * answers 404 without it, so ids of other taxpayers reveal nothing.
 */
class IcaTaxPortalController extends Controller
{
    public function __construct(private IcaPortal $portal) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('ica-tax/Index', [
            'taxpayers' => Representation::query()->active()->where('counter_user_id', $user->id)->with('taxpayer.party')->get()
                ->map(fn (Representation $representation) => [
                    'id' => $representation->taxpayer->id,
                    'identification_number' => $representation->taxpayer->party->identification_number,
                    'name' => $representation->taxpayer->party->name,
                    'commercial_name' => $representation->taxpayer->commercial_name,
                    'role' => $representation->role->label(),
                ]),
            'requests' => RegistrationRequest::query()->where('counter_user_id', $user->id)->latest()->limit(20)->get()
                ->map(fn (RegistrationRequest $registration) => [
                    'id' => $registration->id,
                    'identification' => $registration->identification,
                    'name' => $registration->name,
                    'status' => $registration->status->value,
                    'status_label' => $registration->status->label(),
                    'review_note' => $registration->review_note,
                    'created_at' => LocalDate::of($registration->created_at),
                ]),
            'roles' => $this->roles(),
        ]);
    }

    public function link(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'identification_number' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-\s]+$/'],
            'access_code' => ['required', 'string', 'max:20'],
            'role' => ['required', Rule::enum(PortalRole::class)],
        ], [], ['identification_number' => 'identificación', 'access_code' => 'código de acceso', 'role' => 'calidad']);

        $representation = $this->portal->redeem($this->user($request), $data['identification_number'], $data['access_code'], PortalRole::from($data['role']));

        return to_route('counter.ica.taxpayers.show', $representation->taxpayer_id)
            ->with('counter.success', 'Quedó vinculado al contribuyente.');
    }

    public function show(Request $request, Taxpayer $taxpayer): Response
    {
        $representation = $this->portal->representation($this->user($request), $taxpayer) ?? abort(404);
        $taxpayer->load('party');

        $declarations = Declaration::query()
            ->where('taxpayer_id', $taxpayer->id)
            ->where(fn ($query) => $query->where('status', '!=', DeclarationStatus::DRAFT)->orWhere('filed_via', FiledVia::COUNTER))
            ->with('paymentSlips')
            ->orderByDesc('fiscal_year')->orderByDesc('created_at')
            ->get();

        return Inertia::render('ica-tax/Taxpayer', [
            'taxpayer' => [
                'id' => $taxpayer->id,
                'identification_number' => $taxpayer->party->identification_number,
                'name' => $taxpayer->party->name,
                'commercial_name' => $taxpayer->commercial_name,
                'registration_number' => $taxpayer->registration_number,
                'regime_label' => $taxpayer->regime->label(),
                'status_label' => $taxpayer->status->label(),
                'role' => $representation->role->label(),
            ],
            'declarations' => $declarations->map(fn (Declaration $declaration) => [
                'id' => $declaration->id,
                'number' => $declaration->number,
                'form_type' => $declaration->form_type->label(),
                'fiscal_year' => $declaration->fiscal_year,
                'period' => $declaration->period,
                'version' => $declaration->version,
                'status' => $declaration->status->value,
                'status_label' => $declaration->status->label(),
                'filed_on' => $declaration->filed_on?->toDateString(),
                'total_payable' => MoneyFactory::toDecimalString($declaration->total_payable),
                'open_slip' => $declaration->paymentSlips->first(fn (PaymentSlip $slip) => $slip->status === PaymentSlipStatus::OPEN)?->number,
            ]),
        ]);
    }

    public function createRegistration(): Response
    {
        return Inertia::render('ica-tax/Register', [
            'identificationTypes' => collect(TaxpayerRegistration::IDENTIFICATION_TYPES)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'personTypes' => array_map(fn (PersonType $type) => ['value' => $type->value, 'label' => $type === PersonType::Legal ? 'Persona jurídica' : 'Persona natural'], PersonType::cases()),
            'regimes' => array_map(fn (TaxpayerRegime $regime) => ['value' => $regime->value, 'label' => $regime->label()], TaxpayerRegime::cases()),
            'activities' => EconomicActivity::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])
                ->map(fn (EconomicActivity $activity) => ['id' => $activity->id, 'code' => $activity->code, 'name' => $activity->name]),
            'roles' => $this->roles(),
        ]);
    }

    public function storeRegistration(Request $request): RedirectResponse
    {
        $party = TaxpayerRegistration::existingParty((string) $request->input('identification_number'));
        $isLegal = $request->input('party.person_type') === PersonType::Legal->value;
        $data = $request->validate([
            ...TaxpayerRegistration::rules($party === null, $isLegal, fromCounter: true),
            'role' => ['required', Rule::enum(PortalRole::class)],
        ], [], TaxpayerRegistration::attributes());

        $role = PortalRole::from($data['role']);
        unset($data['role']);
        $this->portal->requestRegistration($this->user($request), $data, $role);

        return to_route('counter.ica.index')
            ->with('counter.success', 'Recibimos su solicitud de inscripción. La tesorería la revisará y le avisará.');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function roles(): array
    {
        return array_map(fn (PortalRole $role) => ['value' => $role->value, 'label' => $role->label()], PortalRole::cases());
    }

    private function user(Request $request): CounterUser
    {
        /** @var CounterUser */
        return $request->user('counter');
    }
}
