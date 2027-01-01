<?php

namespace App\Office\Http\Controllers\Treasury\IcaTax;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\IcaTax\RegistrationRequestStatus;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Models\Treasury\IcaTax\RegistrationRequest;
use App\Office\Models\Treasury\IcaTax\Representation;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\IcaPortal;
use App\Office\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff's side of the ICA Counter: the queue of registration requests,
 * access codes for taxpayers, and revoking a representative.
 */
class IcaPortalAdminController extends Controller
{
    public function __construct(private IcaPortal $portal) {}

    public function requests(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', Rule::enum(RegistrationRequestStatus::class)]]);
        $status = RegistrationRequestStatus::tryFrom($filters['status'] ?? '') ?? RegistrationRequestStatus::PENDING;
        $activities = EconomicActivity::query()->get(['id', 'code', 'name'])->keyBy('id');

        return Inertia::render('treasury/ica-tax/portal/Requests', [
            'requests' => RegistrationRequest::query()->with(['counterUser', 'taxpayer'])->where('status', $status)->latest()->paginate(25)->withQueryString()
                ->through(fn (RegistrationRequest $registration) => [
                    'id' => $registration->id,
                    'identification' => $registration->identification,
                    'name' => $registration->name,
                    'role' => $registration->role()->label(),
                    'requested_by' => ['name' => $registration->counterUser->name, 'email' => $registration->counterUser->email],
                    'commercial_name' => $registration->payload['commercial_name'] ?? null,
                    'establishment' => $registration->payload['establishment']['name'] ?? null,
                    'activities' => collect($registration->payload['activities'] ?? [])->map(fn ($id) => ($activities[$id]->code ?? '?').' '.($activities[$id]->name ?? ''))->values(),
                    'party' => $registration->payload['party'] ?? [],
                    'status' => $registration->status->value,
                    'status_label' => $registration->status->label(),
                    'taxpayer_id' => $registration->taxpayer_id,
                    'review_note' => $registration->review_note,
                    'created_at' => LocalDate::at($registration->created_at)->toDateTimeString(),
                ]),
            'status' => $status->value,
            'statuses' => array_map(fn (RegistrationRequestStatus $case) => ['value' => $case->value, 'label' => $case->label()], RegistrationRequestStatus::cases()),
        ]);
    }

    public function approve(Request $request, RegistrationRequest $registrationRequest): RedirectResponse
    {
        $flags = $request->validate([
            'is_withholding_agent' => ['boolean'],
            'is_self_withholder' => ['boolean'],
            'is_large_taxpayer' => ['boolean'],
        ]);

        $taxpayer = $this->portal->approve($registrationRequest, (string) $request->user('office')->id, $request->user('office')?->identification_number, $flags);

        return to_route('office.treasury.ica_taxpayers.show', $taxpayer)->with('office.success', 'Solicitud aprobada: contribuyente inscrito y solicitante vinculado.');
    }

    public function reject(Request $request, RegistrationRequest $registrationRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], [], ['note' => 'motivo']);

        $this->portal->reject($registrationRequest, (string) $request->user('office')->id, $data['note']);

        return back()->with('office.success', 'Solicitud rechazada.');
    }

    /**
     * A new access code, flashed once: only its hash is kept.
     */
    public function accessCode(Request $request, Taxpayer $taxpayer): RedirectResponse
    {
        IcaFilingService::assertAvailable();
        $data = $request->validate(['valid_days' => ['nullable', 'integer', 'min:1', 'max:90']]);

        $code = $this->portal->issueAccessCode($taxpayer, (string) $request->user('office')->id, (int) ($data['valid_days'] ?? 30));

        $days = (int) ($data['valid_days'] ?? 30);

        return back()->with('office.info', "Código de acceso: {$code} (válido {$days} días). Entréguelo al contribuyente: no se volverá a mostrar.");
    }

    public function revoke(Request $request, Representation $representation): RedirectResponse
    {
        $this->portal->revoke($representation, (string) $request->user('office')->id);

        return back()->with('office.success', 'Representante desvinculado.');
    }
}
