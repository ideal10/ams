<?php

namespace App\Services\Identity;

use App\Models\OAuthClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * What an entity's Financiero says about its own users, before anyone signs
 * in there: the list of them, and whether a username and a password are
 * those of one. It identifies itself with the secret of the entity's sign-in
 * client and not with the bridge's token: an entity without an AMS tenant
 * has no bridge.
 *
 * @phpstan-type FinancieroUser array{id: int, document: string, username: string, name: string, email: string|null, active: bool}
 */
class FinancieroUserApi
{
    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const TIMEOUT_SECONDS = 10;

    private const PAGE_SIZE = 500;

    /** Ideal 10 support in every Financiero; it never belongs to a person. */
    private const SUPPORT_ID = 1;

    /**
     * Every user, active or not.
     *
     * @return list<FinancieroUser>
     *
     * @throws FinancieroUnavailable when any page fails
     */
    public function users(OAuthClient $client): array
    {
        $users = [];
        $after = 0;

        do {
            $page = $this->list($client, ['after' => $after, 'limit' => self::PAGE_SIZE]);
            $users = [...$users, ...$page['users']];
            $next = $page['next'];

            if ($next !== null && $next <= $after) {
                throw new FinancieroUnavailable('Financiero answered the same page twice.');
            }

            $after = $next;
        } while ($after !== null);

        return $users;
    }

    /**
     * @return FinancieroUser|null null when the user does not exist
     *
     * @throws FinancieroUnavailable
     */
    public function user(OAuthClient $client, int $id): ?array
    {
        $user = $this->list($client, ['id' => $id])['users'][0] ?? null;

        return $user !== null && $user['id'] === $id ? $user : null;
    }

    /**
     * The user these credentials belong to, who could sign in with them
     * today; null for any other case, which Financiero does not tell apart.
     *
     * @return FinancieroUser|null
     *
     * @throws FinancieroUnavailable
     */
    public function verify(OAuthClient $client, string $username, #[SensitiveParameter] string $password): ?array
    {
        $answer = $this->answer(
            fn (PendingRequest $http): Response => $http->post('identity-verify', ['username' => $username, 'password' => $password]),
            $client,
            ['verified', 'not_verified'],
        );

        if ($answer['outcome'] === 'not_verified') {
            return null;
        }

        $user = $this->readUser($answer['user'] ?? null);

        return $user['active'] ? $user : throw new FinancieroUnavailable('Financiero verified a user that is not active.');
    }

    /**
     * @param  array<string, int>  $query
     * @return array{users: list<FinancieroUser>, next: int|null}
     */
    private function list(OAuthClient $client, array $query): array
    {
        $answer = $this->answer(fn (PendingRequest $http): Response => $http->get('identity-users', $query), $client, ['listed']);
        $users = $answer['users'] ?? null;
        $next = $answer['next'] ?? null;

        if (! is_array($users) || ! ($next === null || is_int($next))) {
            throw new FinancieroUnavailable('Financiero answered a list this AMS does not understand.');
        }

        return ['users' => array_map($this->readUser(...), array_values($users)), 'next' => $next];
    }

    /**
     * @param  callable(PendingRequest): Response  $send
     * @param  list<string>  $outcomes
     * @return array<string, mixed>
     */
    private function answer(callable $send, OAuthClient $client, array $outcomes): array
    {
        try {
            $response = $send($this->http($client));
        } catch (ConnectionException) {
            throw new FinancieroUnavailable('Financiero does not answer.');
        }

        $answer = $response->json();

        if ($response->status() !== 200 || ! is_array($answer) || ($answer['ok'] ?? null) !== true || ! in_array($answer['outcome'] ?? null, $outcomes, true)) {
            $code = is_array($answer) && is_string($answer['code'] ?? null) ? $answer['code'] : 'no code';

            throw new FinancieroUnavailable("Financiero answered {$response->status()} ({$code}).");
        }

        return $answer;
    }

    /**
     * Redirects are failures: Financiero redirects an endpoint it does not
     * have to its home page.
     */
    private function http(OAuthClient $client): PendingRequest
    {
        $url = $client->financieroUrl('/api');

        if ($url === null || blank($client->service_secret)) {
            throw new FinancieroUnavailable('The client has no Financiero address or no readable secret: run identity:client with --rotate-secret.');
        }

        // The secret and people's passwords travel here.
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' && ! app()->environment('local', 'testing')) {
            throw new FinancieroUnavailable("The Financiero address is not https: {$url}");
        }

        return Http::baseUrl($url)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::TIMEOUT_SECONDS)
            ->withoutRedirecting()
            ->acceptJson()
            ->withToken($client->service_secret);
    }

    /**
     * @return FinancieroUser
     */
    private function readUser(mixed $user): array
    {
        $valid = is_array($user)
            && is_int($user['id'] ?? null) && $user['id'] > self::SUPPORT_ID
            && is_string($user['document'] ?? null)
            && is_string($user['username'] ?? null)
            && is_string($user['name'] ?? null)
            && (($user['email'] ?? null) === null || is_string($user['email']))
            && is_bool($user['active'] ?? null);

        if (! $valid) {
            throw new FinancieroUnavailable('Financiero sent a user this AMS does not understand.');
        }

        return [
            'id' => $user['id'],
            'document' => $user['document'],
            'username' => $user['username'],
            'name' => $user['name'],
            'email' => $user['email'] ?? null,
            'active' => $user['active'],
        ];
    }
}
