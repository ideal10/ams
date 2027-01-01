<?php

namespace App\Http\Controllers;

use App\Mail\FinancieroAccessMail;
use App\Models\IdentityAccessRequest;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Services\Identity\AccessRefused;
use App\Services\Identity\AccountEntities;
use App\Services\Identity\DocumentNumber;
use App\Services\Identity\FinancieroUnavailable;
use App\Services\Identity\FinancieroUserImport;
use App\Services\Identity\FinancieroUserLinks;
use App\Services\Identity\FinancieroUserMatches;
use App\Site\Models\PrivacyPolicyVersion;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

use function Illuminate\Support\defer;

/**
 * Financiero → Acceso a Financiero: people who could not prove which user of
 * an entity's Financiero is theirs, for an operator to approve or refuse, and
 * the accounts with their links. Whoever may update here can give access to
 * any entity's Financiero.
 */
class IdentityAccessController extends Controller
{
    /** Accounts a search shows. */
    private const FOUND = 20;

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:open,approved,refused,closed,expired'],
        ]);
        $status = $filters['status'] ?? 'open';

        $requests = IdentityAccessRequest::query()
            ->with(['account', 'entity'])
            ->when($status === 'open', fn (Builder $query) => $query->open()->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id'))
            ->when($status === 'expired', fn (Builder $query) => $query->where('status', IdentityAccessRequest::PENDING)->where('expires_at', '<=', now()))
            ->when(in_array($status, [IdentityAccessRequest::APPROVED, IdentityAccessRequest::REFUSED, IdentityAccessRequest::CLOSED], true), fn (Builder $query) => $query->where('status', $status))
            ->paginate(40)
            ->withQueryString();

        return Inertia::render('identity-access/Index', [
            'requests' => $requests->getCollection()->map($this->requestRow(...)),
            // Laravel's own pagination markup; the page follows its links with Inertia.
            'pagination' => $requests->hasPages() ? (string) $requests->links('pagination::tailwind') : null,
            'status' => $status,
            'q' => $filters['q'] ?? '',
            'accounts' => filled($filters['q'] ?? null) ? $this->searchAccounts($filters['q']) : null,
        ]);
    }

    public function show(Request $request, IdentityAccessRequest $accessRequest, FinancieroUserMatches $matches): Response
    {
        $text = (string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');
        $account = $accessRequest->account;
        $proved = $accessRequest->proved_financiero_user_id;
        $users = filled($text) ? $matches->search($accessRequest, $text) : $matches->suggest($accessRequest);

        return Inertia::render('identity-access/Request', [
            'request' => [
                ...$this->requestRow($accessRequest),
                'message' => $accessRequest->message,
                'reason' => $accessRequest->reason,
                'decidedBy' => $accessRequest->decidedBy?->name,
                'decidedAt' => $this->date($accessRequest->decided_at),
                'proved' => $proved === null ? null : (IdentityFinancieroUser::query()
                    ->where('entity_id', $accessRequest->entity_id)->where('financiero_user_id', $proved)->value('username') ?? "#{$proved}"),
            ],
            'account' => $this->accountRow($account),
            'sameNumber' => $account->document_number === null ? [] : IdentityAccount::query()
                ->where('document_number', $account->document_number)->whereKeyNot($account->getKey())->with('financieroUsers.entity')->get()
                ->map($this->accountRow(...)),
            'users' => $users->map(fn (IdentityFinancieroUser $user): array => [
                'id' => $user->financiero_user_id,
                'name' => $user->name,
                'username' => $user->username,
                'number' => $user->document,
                'email' => $user->email,
                'active' => $user->is_active,
                'shown' => IdentityFinancieroUser::shownAs($user->only(['document', 'username', 'name'])),
                'proved' => $user->financiero_user_id === $proved,
                'linkedTo' => $user->account === null ? null : ['id' => $user->account->getKey(), 'email' => $user->account->email],
                'differs' => $matches->differences($user, $account),
            ]),
            'q' => $text,
            'importedAt' => $this->date(IdentityFinancieroUser::query()->where('entity_id', $accessRequest->entity_id)->max('imported_at')),
        ]);
    }

    /**
     * Reads the entity's users again: someone may have just been created, or
     * a number corrected.
     */
    public function refresh(IdentityAccessRequest $accessRequest, AccountEntities $entities, FinancieroUserImport $import): RedirectResponse
    {
        try {
            $client = $entities->openClient($accessRequest->entity) ?? throw new FinancieroUnavailable('No open client.');
            $summary = $import->run($client);
        } catch (FinancieroUnavailable $e) {
            throw new AccessRefused('Financiero no responde. Inténtalo en unos minutos.', previous: $e);
        }

        return back()->with('admin.status', __('Usuarios actualizados: :read leídos, :new nuevos, :changed con cambios.', [
            'read' => count($summary['read']), 'new' => count($summary['new']), 'changed' => count($summary['changed']),
        ]));
    }

    public function approve(Request $request, IdentityAccessRequest $accessRequest, FinancieroUserLinks $links): RedirectResponse
    {
        $validated = $request->validate([
            'financiero_user_id' => ['required', 'integer', 'min:2'],
            'shown' => ['required', 'string', 'max:64'],
            'confirmed' => ['boolean'],
        ]);

        $sameNumber = $links->approve($accessRequest, (int) $validated['financiero_user_id'], $validated['shown'], (bool) ($validated['confirmed'] ?? false), $request->user('admin'));
        $this->mail($accessRequest);

        return to_route('admin.identity-access.index')->with('admin.status', $sameNumber
            ? __('Acceso aprobado. Le avisamos a :email.', ['email' => $accessRequest->account->email])
            : __('Acceso aprobado. Le avisamos a :email. Pide a la entidad que corrija el número en Usuarios.', ['email' => $accessRequest->account->email]));
    }

    public function refuse(Request $request, IdentityAccessRequest $accessRequest, FinancieroUserLinks $links): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:300']])['reason'];

        $links->refuse($accessRequest, $reason, $request->user('admin'));
        $this->mail($accessRequest, $reason);

        return to_route('admin.identity-access.index')->with('admin.status', __('Solicitud rechazada. Le avisamos a :email.', ['email' => $accessRequest->account->email]));
    }

    public function account(IdentityAccount $account): Response
    {
        $account->load('financieroUsers.entity');

        return Inertia::render('identity-access/Account', [
            'account' => $this->accountRow($account),
            'links' => $account->financieroUsers->map(fn (IdentityFinancieroUser $user): array => [
                'id' => $user->getKey(),
                'entity' => $user->entity->name,
                'username' => $user->username,
                'name' => $user->name,
                'number' => $user->document,
                'active' => $user->is_active,
                'linkedAt' => $this->date($user->linked_at),
                'byPassword' => $user->linked_by === IdentityFinancieroUser::LINKED_BY_PASSWORD,
            ]),
            'requests' => IdentityAccessRequest::query()->whereBelongsTo($account, 'account')->with(['account', 'entity'])->latest()->latest('id')->limit(40)->get()
                ->map($this->requestRow(...)),
        ]);
    }

    public function updateNumber(Request $request, IdentityAccount $account, FinancieroUserLinks $links): RedirectResponse
    {
        $number = $request->validate(['document_number' => ['required', 'string', 'max:20']])['document_number'];

        $links->changeNumber($account, $number, $request->user('admin'));

        return back()->with('admin.status', __('Número cambiado.'));
    }

    public function unlink(Request $request, IdentityFinancieroUser $user, FinancieroUserLinks $links): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:300']])['reason'];

        $links->undo($user, $reason, $request->user('admin'));

        return back()->with('admin.status', __('Vínculo deshecho.'));
    }

    /**
     * After the answer, so a slow mail server never holds the decision.
     */
    private function mail(IdentityAccessRequest $request, ?string $reason = null): void
    {
        defer(fn () => Mail::to($request->account->email)->locale(config('app.locale'))->send(new FinancieroAccessMail($request->account, $request->entity, $reason)));
    }

    /**
     * Accounts by name, email or number, or by the username they are linked to.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function searchAccounts(string $text): Collection
    {
        $number = DocumentNumber::normalize($text);

        return IdentityAccount::query()
            ->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$text}%")
                ->orWhere('email', 'like', "%{$text}%")
                ->when($number !== null, fn (Builder $query) => $query->orWhere('document_number', $number))
                ->orWhereHas('financieroUsers', fn (Builder $query) => $query->where('username', 'like', "%{$text}%")))
            ->with('financieroUsers.entity')->orderBy('name')->limit(self::FOUND)->get()
            ->map($this->accountRow(...))->toBase();
    }

    /**
     * @return array<string, mixed>
     */
    private function requestRow(IdentityAccessRequest $request): array
    {
        return [
            'id' => $request->getKey(),
            'entity' => $request->entity->name,
            'name' => $request->account->name,
            'email' => $request->account->email,
            'status' => $request->status === IdentityAccessRequest::PENDING && ! $request->isOpen() ? 'expired' : ($request->isOpen() ? 'open' : $request->status),
            'createdAt' => $this->date($request->created_at),
            'expiresAt' => $this->date($request->expires_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function accountRow(IdentityAccount $account): array
    {
        return [
            'id' => $account->getKey(),
            'name' => $account->name,
            'email' => $account->email,
            'number' => $account->document_number,
            'active' => $account->is_active,
            'support' => $account->is_support,
            'createdAt' => $this->date($account->created_at),
            'entities' => $account->financieroUsers->map(fn (IdentityFinancieroUser $user): string => "{$user->entity->name} ({$user->username})")->values(),
        ];
    }

    private function date(CarbonInterface|string|null $date): ?string
    {
        return $date === null ? null : PrivacyPolicyVersion::localDate(Carbon::parse($date));
    }
}
