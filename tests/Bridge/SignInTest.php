<?php

namespace Tests\Bridge;

use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\IdentityAccessRequest;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\OAuthClient;
use App\Office\Models\OfficeUser;
use App\Services\Identity\SigningKey;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Activitylog\Models\Activity;
use Tests\Bridge\Support\Browser;

/**
 * Signing in to Financiero with the one account of IDEAL.10, as the browsers
 * of its people see it: registering by ID number, proving which user is
 * theirs, entering, and going back to passwords.
 *
 * AMS is at http://localhost:{port}, its issuer under /accounts as in
 * production, and Financiero at http://testing.localhost:{port}.
 */
#[Group('bridge')]
class SignInTest extends BridgeTestCase
{
    private const string PASSWORD = 'una clave nueva';

    private const string NOT_VERIFIED = 'Su cuenta de IDEAL.10 no está verificada para esta entidad.';

    private static ?string $key = null;

    private Entity $entity;

    private string $amsUrl;

    private string $financieroUrl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->financiero->hire();
        // Its address is known only now.
        $this->client('--redirect-uri', "{$this->financieroUrl()}/identity/callback", ['--post-logout-uri' => ["{$this->financieroUrl()}/auth/login"]]);
        $this->import();
    }

    protected function amsEnvironment(): array
    {
        return [
            'IDENTITY_ISSUER_ENABLED' => 'true',
            'IDENTITY_ISSUER_URL' => 'http://localhost:{port}/accounts',
            'IDENTITY_ISSUER_PRIVATE_KEY' => self::$key ??= SigningKey::generatePem(),
            // phpunit.xml keeps both in memory, which ends with each request.
            'SESSION_DRIVER' => 'file',
            'MAIL_MAILER' => 'log',
        ];
    }

    protected function financieroEnvironment(): array
    {
        $this->amsUrl = "http://localhost:{$this->ams->port}";
        $this->entity = Entity::query()->where('slug', 'testing')->sole();
        config(['identity.issuer.enabled' => true, 'identity.issuer.url' => "{$this->amsUrl}/accounts"]);

        // The settings AMS prints are the ones Financiero starts with.
        preg_match_all('/^(IDENTITY_\w+)=(.+)$/m', $this->client('--redirect-uri', 'http://testing.localhost/identity/callback'), $printed);

        return [
            ...array_combine($printed[1], $printed[2]),
            'IDENTITY_REDIRECT_URI' => 'http://testing.localhost:{port}/identity/callback',
            'IDENTITY_MODE' => 'idp',
            'AMS_EMBED_PORT' => (string) $this->ams->port,
        ];
    }

    public function test_a_person_registers_from_financiero_proves_their_user_and_enters(): void
    {
        $browser = $this->browser()->open("{$this->financieroUrl()}/identity/login");
        $this->assertStringContainsString('Continúa a Financiero · '.$this->entity->name, $browser->text());

        $this->register($browser, 'ana@correo.test', 'Ana Pérez', '52123456');

        $this->assertStringContainsString("Venía de Financiero · {$this->entity->name}", $browser->text());
        $this->assertStringContainsString("{$this->entity->name} Pendiente", $browser->text());
        $this->assertStringNotContainsString('PUENTEANA', $browser->text());

        $this->verify($browser, 'puenteana', 'Otra clave');
        $this->assertStringContainsString('El usuario o la contraseña no coinciden.', $browser->text());
        // The hash Financiero keeps is not a password.
        $this->verify($browser, 'puenteana', hash('sha256', 'Clave vieja 1'));
        $this->assertStringContainsString('El usuario o la contraseña no coinciden.', $browser->text());

        $this->verify($browser, 'puenteana', 'Clave vieja 1');
        $this->assertStringContainsString("{$this->entity->name} Verificada", $browser->text());
        $browser->follow('Continuar');
        $this->assertEntered($browser, 2, 'PUENTEANA', '52.123.456');
        $this->assertSame('Tesorería', $this->financieroSession($browser)['perfil']);
        $this->assertStringNotContainsString('Clave vieja 1', $this->ams->output().$this->financiero->output());

        // The next time nobody asks for anything.
        $browser->visited = [];
        $browser->open("{$this->amsUrl}/accounts")->follow('Abrir Financiero');
        $this->assertEntered($browser, 2, 'PUENTEANA', '52.123.456');
        $this->assertStringNotContainsString('/accounts/login', implode(' ', $browser->visited));

        // And the AMS pages inside Financiero know the same person.
        $embedded = $browser->open("{$this->financieroUrl()}/bridge-test/embed")->json()['url'];
        $this->assertStringStartsWith("http://testing.localhost:{$this->ams->port}/office/embed/login?", $embedded);
        $office = $this->browser()->open($embedded);
        $this->assertSame([200, '/office'], [$office->status, rtrim($office->path(), '/')], $office->text());
        $this->assertSame('52.123.456', OfficeUser::query()->where('username', 'PUENTEANA')->sole()->identification_number);
    }

    public function test_registering_before_the_switch_and_opening_it_with_another_person_signed_in(): void
    {
        $this->financiero->restart(['IDENTITY_MODE' => 'legacy']);
        $shared = $this->browser();
        $this->signInWithPassword($shared, 'puentebeto', 'clave beto');
        $this->assertSame('PUENTEBETO', $this->financieroSession($shared)['nickusu']);

        $this->register($shared, 'ana@correo.test', 'Ana Pérez', '52.123.456');
        $this->verify($shared, 'PUENTEANA', 'Clave vieja 1');
        $shared->follow('Abrir Financiero');

        $this->assertSame("{$this->financieroUrl()}/auth/login", $shared->url);
        $this->assertSame(200, $shared->status);
        $this->assertStringContainsString('BIENVENIDO A ENTIDAD DE PRUEBA', $shared->text());
        $this->assertSignedOut($shared);

        // Until the switch, the password of always.
        $this->signInWithPassword($shared, 'puentebeto', 'clave beto');
        $this->assertSame('PUENTEBETO', $this->financieroSession($shared)['nickusu']);

        $this->financiero->restart(['IDENTITY_MODE' => 'idp']);
        $shared->open("{$this->amsUrl}/accounts")->follow('Abrir Financiero');

        $this->assertEntered($shared, 2, 'PUENTEANA', '52.123.456');
        $this->assertStringNotContainsString('BETO', json_encode($this->financieroSession($shared)));
    }

    public function test_someone_whose_number_is_wrong_in_financiero_enters_once_an_operator_approves(): void
    {
        $browser = $this->browser();
        $this->register($browser, 'caro@correo.test', 'Caro Paz', '41.222.333');
        $this->assertStringContainsString('No encontramos entidades con su número de identificación.', $browser->text());

        // Coming from Financiero they get to the same page, and no session.
        $browser->open("{$this->financieroUrl()}/identity/login");
        $this->assertSame("{$this->amsUrl}/accounts/entities/{$this->entity->getKey()}", $browser->url);
        $this->assertSignedOut($browser);

        $this->verify($browser, 'PUENTECARO', 'Clave caro 1');
        $this->assertStringContainsString('en Financiero ese usuario tiene otro número de identificación. Pida la aprobación.', $browser->text());
        $browser->submit('/request', ['message' => 'Cajera, 300 123 4567']);
        $this->assertStringContainsString('Le escribiremos a caro@correo.test.', $browser->text());

        $request = IdentityAccessRequest::query()->sole();
        $operator = $this->operator()->open("{$this->amsUrl}/admin/acceso-financiero/solicitudes/{$request->getKey()}");
        $this->assertSame('PUENTECARO', $operator->props()['request']['proved']);
        $user = collect($operator->props()['users'])->firstWhere('proved', true);
        $decision = ['financiero_user_id' => $user['id'], 'shown' => $user['shown']];
        $operator->post("{$operator->url}/aprobar", $decision);
        $this->assertSame('pending', $request->refresh()->status, 'the number differs and nobody confirmed it');
        $operator->post("{$this->amsUrl}/admin/acceso-financiero/solicitudes/{$request->getKey()}/aprobar", [...$decision, 'confirmed' => '1']);
        $this->assertSame('approved', $request->refresh()->status, json_encode($operator->props()['flash'] ?? null));
        $this->assertStringContainsString("Ya puede entrar al Financiero de {$this->entity->name}", $this->mail());

        $browser->open("{$this->financieroUrl()}/identity/login");
        $this->assertEntered($browser, 4, 'PUENTECARO', '0');

        // The entity corrects the number: the next import learns it.
        $this->financiero->books->exec("UPDATE usuarios SET cc_usu = '41.222.333' WHERE id_usu = 4");
        $browser->open("{$this->financieroUrl()}/identity/login");
        $this->assertRefused($browser, self::NOT_VERIFIED);
        $this->import('--refresh');
        $browser->open("{$this->financieroUrl()}/identity/login");
        $this->assertEntered($browser, 4, 'PUENTECARO', '41.222.333');

        $link = IdentityFinancieroUser::query()->where('financiero_user_id', 4)->sole();
        $operator->open("{$this->amsUrl}/admin/acceso-financiero/cuentas/{$link->identity_account_id}")
            ->post("{$this->amsUrl}/admin/acceso-financiero/vinculos/{$link->getKey()}", ['_method' => 'DELETE', 'reason' => 'Ya no trabaja allá']);
        $this->assertNull($link->refresh()->identity_account_id);
        $browser->open("{$this->financieroUrl()}/identity/login");
        $this->assertSame("{$this->amsUrl}/accounts/entities/{$this->entity->getKey()}", $browser->url);
    }

    public function test_a_user_given_to_someone_else_is_no_longer_of_who_had_it(): void
    {
        $ana = $this->signedIn('ana@correo.test', '52123456', 'PUENTEANA', 'Clave vieja 1');
        $ana->open("{$this->financieroUrl()}/identity/login");
        $this->assertEntered($ana, 2, 'PUENTEANA', '52.123.456');

        $this->financiero->books->exec("UPDATE usuarios SET cc_usu = '80111222', nom_usu = 'Dora luz', pass_usu = SHA2('Clave de Dora', 256) WHERE id_usu = 2");
        $ana->open("{$this->financieroUrl()}/identity/login");
        $this->assertRefused($ana, self::NOT_VERIFIED);

        $dora = $this->signedIn('dora@correo.test', '80111222', 'PUENTEANA', 'Clave de Dora');
        $dora->open("{$this->financieroUrl()}/identity/login");
        $this->assertEntered($dora, 2, 'PUENTEANA', '80111222');

        $ana->open("{$this->financieroUrl()}/identity/login");
        $this->assertSame("{$this->amsUrl}/accounts/entities/{$this->entity->getKey()}", $ana->url);
        $this->assertSignedOut($ana);
    }

    /**
     * @param  array<string, string>  $settings
     */
    #[DataProvider('refusals')]
    public function test_financiero_refuses(?string $change, array $settings, string $message): void
    {
        $browser = $this->signedIn('ana@correo.test', '52123456', 'PUENTEANA', 'Clave vieja 1');

        if ($change !== null) {
            $this->financiero->books->exec($change);
        }
        if ($settings !== []) {
            $this->financiero->restart($settings);
        }

        $browser->open("{$this->financieroUrl()}/identity/login");
        $this->assertRefused($browser, $message);
    }

    /**
     * @return array<string, array{string|null, array<string, string>, string}>
     */
    public static function refusals(): array
    {
        $notActive = 'El usuario no está activo en Financiero.';

        return [
            'an inactive user' => ["UPDATE usuarios SET est_usu = '2' WHERE id_usu = 2", [], $notActive],
            'a user whose role was deleted' => ['DELETE FROM roles WHERE id_rol = 5', [], $notActive],
            'a deleted user' => ['DELETE FROM usuarios WHERE id_usu = 2', [], self::NOT_VERIFIED],
            'the token of another entity' => [null, ['IDENTITY_ENTITY_ID' => '01JGH7X1Z3B5D7F9H1K3M5P7R9'], 'Su cuenta de IDEAL.10 no inició sesión para esta entidad.'],
            'what AMS refuses to a wrong secret' => [null, ['IDENTITY_CLIENT_SECRET' => 'otro'], 'No fue posible comunicarse con IDEAL.10.'],
        ];
    }

    public function test_an_answer_is_good_once_and_only_for_the_browser_that_asked(): void
    {
        $ana = $this->signedIn('ana@correo.test', '52123456', 'PUENTEANA', 'Clave vieja 1');
        $ana->open("{$this->financieroUrl()}/identity/login");
        $this->assertEntered($ana, 2, 'PUENTEANA', '52.123.456');
        $answer = $this->lastVisited($ana, '/identity/callback');
        $notValid = 'La solicitud de inicio de sesión venció o no es válida.';

        $other = $this->browser()->open($answer);
        $this->assertRefused($other, $notValid);

        // The code again, with a state that is good.
        $other->open("{$this->financieroUrl()}/identity/login");
        parse_str((string) parse_url($this->lastVisited($other, '/accounts/oauth/authorize'), PHP_URL_QUERY), $asked);
        $other->open(preg_replace('/(?<=[?&]state=)[^&]+/', $asked['state'], $answer));
        $this->assertRefused($other, 'No fue posible comunicarse con IDEAL.10.');

        $other->open("{$this->financieroUrl()}/identity/login");
        $this->financiero->expireSignIns();
        $other->submit('/accounts/login', ['email' => 'ana@correo.test', 'password' => self::PASSWORD]);
        $this->assertRefused($other, $notValid);
        $other->follow('Intentar de nuevo');
        $this->assertEntered($other, 2, 'PUENTEANA', '52.123.456');
    }

    public function test_signing_out_ends_both_sessions_and_a_revoked_client_signs_nobody_in(): void
    {
        $browser = $this->signedIn('ana@correo.test', '52123456', 'PUENTEANA', 'Clave vieja 1');
        $browser->open("{$this->financieroUrl()}/identity/login");
        $this->assertEntered($browser, 2, 'PUENTEANA', '52.123.456');

        $browser->open("{$this->financieroUrl()}/auth/logout");

        $this->assertStringContainsString("{$this->financieroUrl()}/auth/login", implode(' ', $browser->visited));
        $this->assertSame("{$this->amsUrl}/accounts/login", $browser->url);
        $this->assertSignedOut($browser);

        $this->client('--revoke');
        $browser->open("{$this->financieroUrl()}/identity/login");
        $this->assertSame(400, $browser->status);
        $this->assertStringContainsString('La aplicación que pidió el ingreso no está registrada.', $browser->text());
    }

    public function test_with_ams_down_the_entity_goes_back_to_passwords_and_later_returns(): void
    {
        $ana = $this->signedIn('ana@correo.test', '52123456', 'PUENTEANA', 'Clave vieja 1');
        $ana->open("{$this->financieroUrl()}/identity/login");
        $this->assertEntered($ana, 2, 'PUENTEANA', '52.123.456');

        $this->ams->stop();
        $this->assertSame('PUENTEANA', $this->financieroSession($ana)['nickusu'], 'whoever is in goes on');
        $beto = $this->browser()->open("{$this->financieroUrl()}/identity/login");
        $this->assertRefused($beto, 'No fue posible comunicarse con IDEAL.10. Intente en unos minutos o llame a soporte.');
        $this->assertStringContainsString('ingresa con su cuenta IDEAL.10', $this->passwordAnswer($beto, 'puentebeto', 'clave beto')['msg']);

        $this->financiero->restart(['IDENTITY_MODE' => 'legacy']);
        $this->signInWithPassword($beto, 'puentebeto', 'clave beto');
        $this->assertSame('PUENTEBETO', $this->financieroSession($beto)['nickusu']);
        // Proving the user in AMS did not touch the old password.
        $this->signInWithPassword($office = $this->browser(), 'puenteana', 'Clave vieja 1');
        $this->assertSame('PUENTEANA', $this->financieroSession($office)['nickusu']);

        $this->ams->restart();
        $this->financiero->restart(['IDENTITY_MODE' => 'idp']);
        $ana->open("{$this->financieroUrl()}/identity/login");
        $this->assertEntered($ana, 2, 'PUENTEANA', '52.123.456');
    }

    public function test_the_shared_support_account_enters_as_user_1_and_leaves_a_record(): void
    {
        $this->command('identity:support', ['email' => 'soporte@ideal.test', '--grant' => true]);
        $support = IdentityAccount::query()->where('email', 'soporte@ideal.test')->sole();
        $support->forceFill(['password' => 'una clave de soporte'])->save();

        $browser = $this->browser()->open("{$this->financieroUrl()}/identity/login")
            ->submit('/accounts/login', ['email' => 'soporte@ideal.test', 'password' => 'una clave de soporte']);

        $this->assertEntered($browser, 1, 'PUENTEIDEAL', '900633164');
        $entry = tenancy()->central(fn (): Activity => Activity::query()->where('event', 'support_entry')->sole());
        $this->assertSame([$this->entity->getKey(), $support->getKey(), '127.0.0.1'], [$entry->subject_id, $entry->causer_id, $entry->getProperty('ip')]);
    }

    private function browser(): Browser
    {
        return new Browser;
    }

    private function financieroUrl(): string
    {
        return $this->financieroUrl ??= "http://testing.localhost:{$this->financiero->port()}";
    }

    /**
     * Runs `identity:client` for the entity.
     *
     * @param  array<string, mixed>  $more
     */
    private function client(string $option, string|bool $value = true, array $more = []): string
    {
        return $this->command('identity:client', ['entity' => ['testing'], $option => is_string($value) ? [$value] : $value, ...$more]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function command(string $name, array $arguments): string
    {
        [$exitCode, $output] = tenancy()->central(fn (): array => [Artisan::call($name, $arguments), Artisan::output()]);
        $this->assertSame(0, $exitCode, $output);

        return $output;
    }

    /**
     * Copies Financiero's users, which opens registration.
     */
    private function import(?string $option = null): void
    {
        $this->command('identity:import-financiero-users', $option === null ? ['entity' => ['testing']] : [$option => true]);
        $this->assertNotNull(OAuthClient::query()->sole()->users_imported_at);
    }

    /**
     * From any page of AMS: email, mailed link, name, number and password.
     */
    private function register(Browser $browser, string $email, string $name, string $number): void
    {
        $browser->open("{$this->amsUrl}/accounts/login")->follow('¿Primera vez? Cree su cuenta')->submit('/accounts/register', ['email' => $email]);
        $this->assertStringContainsString('Revise su correo', $browser->text());

        $this->assertNotSame(0, preg_match_all("#{$this->amsUrl}/accounts/password/reset/[0-9a-f]+\?email=[^\s\"<\])]+#", $this->mail(), $links), 'no link was mailed');
        $browser->open(html_entity_decode(end($links[0])))->submit('/accounts/password/reset', [
            'name' => $name, 'document_number' => $number, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]);
        $this->assertSame('/accounts', rtrim($browser->path(), '/'), $browser->text());
    }

    /**
     * Someone registered before, signed in to AMS, who proved that user.
     */
    private function signedIn(string $email, string $number, string $username, string $password): Browser
    {
        IdentityAccount::factory()->create(['email' => $email, 'document_number' => $number, 'password' => self::PASSWORD, 'password_changed_at' => now()->subMinute()]);
        $browser = $this->browser()->open("{$this->amsUrl}/accounts/login")->submit('/accounts/login', ['email' => $email, 'password' => self::PASSWORD]);
        $this->verify($browser, $username, $password);
        $this->assertStringContainsString("{$this->entity->name} Verificada", $browser->text());

        return $browser;
    }

    private function verify(Browser $browser, string $username, string $password): void
    {
        $browser->open("{$this->amsUrl}/accounts/entities/{$this->entity->getKey()}")->submit('/verify', ['username' => $username, 'password' => $password]);
    }

    /**
     * An operator of the Admin who may approve.
     */
    private function operator(): Browser
    {
        $user = tenancy()->central(fn (): AdminUser => AdminUser::factory()->withPermissions('identity-access.view', 'identity-access.update')->create());

        return $this->browser()->open("{$this->amsUrl}/admin/login")->post("{$this->amsUrl}/admin/login", ['username' => $user->username, 'password' => 'password']);
    }

    private function signInWithPassword(Browser $browser, string $username, string $password): void
    {
        $this->assertSame(['status' => true, 'msg' => 'Sesión iniciada.'], $this->passwordAnswer($browser, $username, $password));
    }

    /**
     * What the script of Financiero's own form is told.
     *
     * @return array<string, mixed>
     */
    private function passwordAnswer(Browser $browser, string $username, string $password): array
    {
        return $browser->post("{$this->financieroUrl()}/Auth/Login/loginUser", ['usuario' => $username, 'contrasena' => $password])->json();
    }

    /**
     * Every mail AMS sent, which its log keeps.
     */
    private function mail(): string
    {
        return $this->ams->output();
    }

    /**
     * @return array<string, mixed>
     */
    private function financieroSession(Browser $browser): array
    {
        $page = clone $browser;

        return $page->open("{$this->financieroUrl()}/bridge-test/session")->json();
    }

    private function lastVisited(Browser $browser, string $path): string
    {
        return collect($browser->visited)->last(fn (string $url): bool => parse_url($url, PHP_URL_PATH) === $path);
    }

    private function assertEntered(Browser $browser, int $id, string $username, string $document): void
    {
        $this->assertSame("{$this->financieroUrl()}/principal/inicio", $browser->url, $browser->text());
        $session = $this->financieroSession($browser);
        $this->assertSame([true, $id, $username, $document], [$session['login'] ?? null, (int) ($session['id'] ?? 0), $session['nickusu'] ?? null, $session['cedulausu'] ?? null]);
    }

    private function assertRefused(Browser $browser, string $message): void
    {
        $this->assertSame("{$this->financieroUrl()}/auth/login?sso=failed", $browser->url, $browser->text());
        $this->assertStringContainsString($message, $browser->text());
        $this->assertSignedOut($browser);
    }

    private function assertSignedOut(Browser $browser): void
    {
        $this->assertSame([], array_intersect_key($this->financieroSession($browser), array_flip(['login', 'id', 'nickusu', 'cedulausu'])));
    }
}
