<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\OAuthClient;
use App\Services\Identity\AccountEntities;
use App\Services\Identity\DocumentNumber;
use App\Services\Identity\FinancieroUnavailable;
use App\Services\Identity\FinancieroUserApi;
use App\Services\Identity\FinancieroUserLinks;
use App\Services\Identity\LinkOutcome;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * "Sus entidades" and the page where a person proves, once per entity, which
 * Financiero user is theirs, with its old username and password.
 *
 * An entity's page looks the same whether or not the person's number exists
 * there. Only after a right password does it say anything about the user.
 */
class EntityAccessController extends Controller
{
    /** The client the person was going to when the mailed link signed them in. */
    public const SESSION_CAME_FROM = 'identity.came_from';

    public function __construct(private AccountEntities $entities) {}

    public function index(Request $request): View
    {
        $account = $this->account();
        $open = $this->entities->open();
        $states = $account->is_support
            ? $open->mapWithKeys(fn (OAuthClient $client): array => [$client->entity_id => AccountEntities::LINKED])->all()
            : $this->entities->states($account);

        return view('identity.home', [
            'account' => $account,
            'rows' => $open->filter(fn (OAuthClient $client): bool => isset($states[$client->entity_id]))
                ->map(fn (OAuthClient $client): array => ['client' => $client, 'state' => $states[$client->entity_id]]),
            'open' => $account->is_support ? collect() : $open,
            'cameFrom' => $this->cameFrom($request, $states),
            'status' => $request->session()->get('identity.status'),
        ]);
    }

    public function show(Request $request, Entity $entity): View|RedirectResponse
    {
        $client = $this->client($entity);
        $account = $this->account();

        if ($account->is_support) {
            return to_route('identity.home');
        }

        return view('identity.entity', [
            'account' => $account,
            'client' => $client,
            'linked' => ($this->entities->states($account)[$entity->getKey()] ?? null) === AccountEntities::LINKED,
            'status' => $request->session()->get('identity.status'),
        ]);
    }

    public function verify(Request $request, Entity $entity, FinancieroUserApi $api, FinancieroUserLinks $links): RedirectResponse
    {
        $client = $this->client($entity);
        $account = $this->account();
        abort_if($account->is_support, 403);

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        // Counted before asking and given back unless it fails, so tries sent together cannot all pass.
        $attempts = $this->countAttempt($account, $entity, $validated['username']);

        try {
            $user = $api->verify($client, $validated['username'], $validated['password']);
        } catch (FinancieroUnavailable $e) {
            $this->forgetAttempt($attempts);
            Log::error('A Financiero user could not be verified', ['entity_id' => $entity->getKey(), 'reason' => $e->getMessage()]);

            throw $this->refused(__('El Financiero de esta entidad no responde. Intente en unos minutos.'));
        }

        if ($user === null) {
            throw $this->refused(__('El usuario o la contraseña no coinciden.'));
        }

        $this->forgetAttempt($attempts);

        // From here on the person knew the password, so the answer may say what is wrong.
        if ($account->document_number === null || DocumentNumber::normalize($user['document']) !== $account->document_number) {
            throw $this->refused(__('El usuario y la contraseña son correctos, pero en Financiero ese usuario tiene otro número de identificación.'));
        }

        return match ($links->link($account, $entity, $user, IdentityFinancieroUser::LINKED_BY_PASSWORD)) {
            LinkOutcome::Linked => to_route('identity.home')->with('identity.status', __('Verificó :entity. Ya puede abrir su Financiero con esta cuenta.', ['entity' => $entity->name])),
            LinkOutcome::TakenByAnother => throw $this->refused(__('Ese usuario ya está vinculado a otra cuenta.')),
            LinkOutcome::AlreadyHasOne => throw $this->refused(__('Ya tiene un usuario en esta entidad.')),
        };
    }

    private function account(): IdentityAccount
    {
        /** @var IdentityAccount */
        return Auth::guard('identity')->user();
    }

    private function client(Entity $entity): OAuthClient
    {
        return $this->entities->openClient($entity) ?? abort(404);
    }

    private function refused(string $message): ValidationException
    {
        return ValidationException::withMessages(['password' => $message]);
    }

    /**
     * Wrong passwords: 5 in 15 minutes for an account in an entity, 20 an
     * hour for the account and for the username.
     *
     * @return array<string, int> what was counted: seconds by key
     */
    private function countAttempt(IdentityAccount $account, Entity $entity, string $username): array
    {
        $attempts = [];

        foreach ([
            ["identity-verify:{$account->getKey()}:{$entity->getKey()}", 5, 900],
            ["identity-verify-account:{$account->getKey()}", 20, 3600],
            ["identity-verify-user:{$entity->getKey()}:".sha1(mb_strtolower(trim($username))), 20, 3600],
        ] as [$key, $limit, $seconds]) {
            $attempts[$key] = $seconds;

            if (RateLimiter::hit($key, $seconds) > $limit) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
                $this->forgetAttempt($attempts);

                throw $this->refused(trans_choice('Demasiados intentos. Espere :count minuto e inténtelo de nuevo.|Demasiados intentos. Espere :count minutos e inténtelo de nuevo.', $minutes));
            }
        }

        return $attempts;
    }

    /**
     * @param  array<string, int>  $attempts
     */
    private function forgetAttempt(array $attempts): void
    {
        foreach ($attempts as $key => $seconds) {
            RateLimiter::decrement($key, $seconds);
        }
    }

    /**
     * Where to go on, for someone an application sent to sign in and who
     * created the account on the way.
     *
     * @param  array<string, string>  $states
     * @return array{label: string, url: string}|null
     */
    private function cameFrom(Request $request, array $states): ?array
    {
        $client = OAuthClient::query()->with('entity')->find($request->session()->get(self::SESSION_CAME_FROM));

        if ($client === null || ! $client->isUsable()) {
            return null;
        }

        $url = match (true) {
            $client->product !== OAuthClient::PRODUCT_FINANCIERO => $client->entity->officeUrl(),
            ($states[$client->entity_id] ?? null) === AccountEntities::LINKED => $client->financieroUrl('/identity/login'),
            $this->entities->openClient($client->entity) !== null => route('identity.entities.show', $client->entity),
            default => null,
        };

        return $url === null ? null : ['label' => $client->productLabel().' · '.$client->entity->name, 'url' => $url];
    }
}
