<?php

namespace Tests\Admin\Feature;

use App\Mail\PrivacyPolicyCodeMail;
use App\Models\AdminUser;
use App\PolicyPublishCode;
use App\Site\Models\ContactMessage;
use App\Site\Models\PrivacyPolicyVersion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Contacto → Política de datos: immutable versions. Drafts are saved without
 * being public, publishing (confirmed by a code sent by email) creates the
 * next version, the one in force can be withdrawn the same way, and each
 * contact message keeps the version its sender accepted.
 */
class PrivacyPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    /**
     * Publishes like the panel does: asks for the code (sent to the
     * publisher's email), then publishes with it and the declaration.
     * Returns the last response (an error stops at the first one).
     */
    private function publishText(string $content): TestResponse
    {
        // A minute apart, as the panel allows one code a minute.
        $this->travel(61)->seconds();
        $sent = Mail::sent(PrivacyPolicyCodeMail::class)->count();
        $response = $this->post(route('admin.privacy-policy.send-code'), ['content' => $content]);

        if (Mail::sent(PrivacyPolicyCodeMail::class)->count() === $sent) {
            return $response;
        }

        return $this->post(route('admin.privacy-policy.publish'), ['content' => $content, 'declaration' => true, 'code' => $this->lastCode()]);
    }

    /** Withdraws the version in force like the panel does (code by email). */
    private function withdrawCurrent(string $reason = 'Se publicó con un error en el NIT'): TestResponse
    {
        $this->travel(61)->seconds();
        $this->post(route('admin.privacy-policy.send-withdraw-code'), ['reason' => $reason, 'declaration' => true])->assertSessionHasNoErrors();

        return $this->post(route('admin.privacy-policy.withdraw'), ['reason' => $reason, 'declaration' => true, 'code' => $this->lastCode()]);
    }

    private function lastCode(): string
    {
        return Mail::sent(PrivacyPolicyCodeMail::class)->last()->code;
    }

    private function editor(): AdminUser
    {
        return AdminUser::factory()
            ->withPermissions('privacy-policy.view', 'privacy-policy.update', 'privacy-policy.publish')
            ->create(['name' => 'Laura', 'email' => 'laura@example.com']);
    }

    private function actingAsEditor(): static
    {
        return $this->actingAs($this->editor(), 'admin');
    }

    private function publishDirectly(string $content = 'Texto {{fecha_vigencia}}'): PrivacyPolicyVersion
    {
        return PrivacyPolicyVersion::publish(PrivacyPolicyVersion::create(['content' => $content]), AdminUser::factory()->create());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'index' => ['GET', 'admin.privacy-policy.index', 'privacy-policy.view'],
            'show' => ['GET', 'admin.privacy-policy.show', 'privacy-policy.view'],
            'edit' => ['GET', 'admin.privacy-policy.edit', 'privacy-policy.update'],
            'update' => ['PUT', 'admin.privacy-policy.update', 'privacy-policy.update'],
            'discard' => ['DELETE', 'admin.privacy-policy.discard', 'privacy-policy.update'],
            'send code' => ['POST', 'admin.privacy-policy.send-code', 'privacy-policy.publish'],
            'publish' => ['POST', 'admin.privacy-policy.publish', 'privacy-policy.publish'],
            'send withdraw code' => ['POST', 'admin.privacy-policy.send-withdraw-code', 'privacy-policy.publish'],
            'withdraw' => ['POST', 'admin.privacy-policy.withdraw', 'privacy-policy.publish'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_each_route_needs_its_permission(string $method, string $route, string $permission): void
    {
        $url = route($route, app('router')->getRoutes()->getByName($route)->parameterNames() ? [$this->publishDirectly()] : []);

        $this->actingAs(AdminUser::factory()->withPermissions('contact-messages.view', 'contact-messages.update', 'contact-messages.delete')->create(), 'admin')
            ->json($method, $url)
            ->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions($permission)->create(), 'admin');
        $this->assertNotSame(403, $this->json($method, $url)->getStatusCode());
    }

    public function test_guests_are_sent_to_the_sign_in(): void
    {
        $this->get(route('admin.privacy-policy.index'))->assertRedirect(route('admin.login'));
    }

    public function test_it_starts_empty(): void
    {
        $this->actingAsEditor();

        $this->get(route('site.privacy-policy'))->assertNotFound();
        $this->get(route('admin.privacy-policy.index'))->assertInertia(fn (Assert $page) => $page
            ->component('privacy-policy/Index')
            ->where('current', null)
            ->where('draft', null)
            ->where('withdrawn', null)
            ->has('versions', 0)
            ->where('hasEmail', true)
        );
        $this->get(route('admin.privacy-policy.edit'))->assertInertia(fn (Assert $page) => $page
            ->component('privacy-policy/Edit')
            ->where('content', '')
            ->where('hasDraft', false)
            ->where('nextNumber', 1)
            ->where('datePlaceholder', '{{fecha_vigencia}}')
            ->where('pendingCode', null)
        );
    }

    public function test_saving_a_draft_does_not_publish_it(): void
    {
        $this->actingAsEditor()
            ->put(route('admin.privacy-policy.update'), ['content' => "## Borrador nuevo\r\n\r\nTexto"])
            ->assertRedirect(route('admin.privacy-policy.edit'))
            ->assertSessionHas('admin.status', 'Borrador guardado. Aún no está publicado.');

        $this->assertSame("## Borrador nuevo\n\nTexto", PrivacyPolicyVersion::draft()->content);
        $this->assertNull(PrivacyPolicyVersion::current());
        $this->get(route('admin.privacy-policy.index'))->assertInertia(fn (Assert $page) => $page->where('draft.differs', true));
    }

    public function test_publishing_creates_numbered_versions_and_keeps_the_old_ones(): void
    {
        $this->actingAsEditor();

        $this->publishText('Texto uno {{fecha_vigencia}}')
            ->assertRedirect(route('admin.privacy-policy.index'))
            ->assertSessionHas('admin.status', 'Se publicó la versión 1. Desde ahora es la que se muestra y se acepta en el formulario.');
        $this->publishText('Texto dos {{fecha_vigencia}}');

        $v1 = PrivacyPolicyVersion::where('number', 1)->first();
        $v2 = PrivacyPolicyVersion::current();

        $this->assertSame('Texto uno {{fecha_vigencia}}', $v1->content);
        $this->assertSame(2, $v2->number);
        $this->assertSame('Laura', $v2->published_by_name);
        $this->assertNull(PrivacyPolicyVersion::draft());

        $this->assertFalse($v1->lifetime()['isCurrent']);
        $this->assertSame(2, $v1->lifetime()['replacedBy']);
        $this->assertTrue($v2->lifetime()['isCurrent']);

        $this->get(route('admin.privacy-policy.show', $v1))->assertInertia(fn (Assert $page) => $page
            ->component('privacy-policy/Show')
            ->where('version.number', 1)
            ->where('version.accepted', 0)
            ->where('version.html', fn (string $html) => str_contains($html, 'Texto uno'))
        );
        $this->get(route('site.privacy-policy'))->assertInertia(fn (Assert $page) => $page
            ->component('PrivacyPolicy')
            ->where('html', fn (string $html) => str_contains($html, 'Texto dos'))
        );
    }

    public function test_a_draft_cannot_be_opened_as_a_version(): void
    {
        $this->actingAsEditor();
        $draft = PrivacyPolicyVersion::create(['content' => 'Borrador']);

        $this->get(route('admin.privacy-policy.show', $draft))->assertNotFound();
    }

    public function test_publishing_the_same_text_as_the_current_version_is_refused(): void
    {
        $this->actingAsEditor();
        $this->publishText('Igual {{fecha_vigencia}}');

        $this->publishText('Igual {{fecha_vigencia}}')->assertSessionHasErrors('content');
        $this->assertSame(1, PrivacyPolicyVersion::published()->count());
    }

    public function test_a_published_version_cannot_be_changed_or_deleted(): void
    {
        $version = $this->publishDirectly('Texto');

        try {
            $version->update(['content' => 'Otro']);
            $this->fail('A published version was changed.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $version->delete();
    }

    public function test_the_draft_can_be_discarded(): void
    {
        PrivacyPolicyVersion::create(['content' => 'Borrador']);

        $this->actingAsEditor()->delete(route('admin.privacy-policy.discard'))
            ->assertRedirect(route('admin.privacy-policy.index'))
            ->assertSessionHas('admin.status', 'Borrador descartado.');

        $this->assertNull(PrivacyPolicyVersion::draft());
    }

    public function test_view_only_can_read_but_not_edit_or_publish(): void
    {
        $version = $this->publishDirectly();
        $this->actingAs(AdminUser::factory()->withPermissions('privacy-policy.view')->create(), 'admin');

        $this->get(route('admin.privacy-policy.index'))->assertOk();
        $this->get(route('admin.privacy-policy.show', $version))->assertOk();
        $this->getJson(route('admin.privacy-policy.edit'))->assertForbidden();
        $this->putJson(route('admin.privacy-policy.update'), ['content' => 'x'])->assertForbidden();
        $this->postJson(route('admin.privacy-policy.publish'), ['content' => 'x'])->assertForbidden();
    }

    public function test_the_history_counts_the_messages_that_accepted_each_version(): void
    {
        $this->actingAsEditor();
        $this->publishText('Texto uno {{fecha_vigencia}}');
        ContactMessage::factory()->acceptingPolicy(PrivacyPolicyVersion::current())->create();

        $this->get(route('admin.privacy-policy.index'))->assertInertia(fn (Assert $page) => $page
            ->component('privacy-policy/Index')
            ->where('current.number', 1)
            ->where('current.publishedBy', 'Laura')
            ->where('versions.0.number', 1)
            ->where('versions.0.accepted', 1)
        );
    }

    public function test_a_message_shows_the_version_its_sender_accepted_even_after_it_changed(): void
    {
        $this->actingAsEditor();
        $this->publishText('Lo que aceptó Ana {{fecha_vigencia}}');
        $message = ContactMessage::factory()->acceptingPolicy(PrivacyPolicyVersion::current())->create(['ip_address' => '10.0.0.1']);
        $this->publishText('Texto nuevo {{fecha_vigencia}}');

        $this->actingAs(AdminUser::factory()->withPermissions('contact-messages.view')->create(), 'admin')
            ->get(route('admin.contact-messages.show', $message))
            ->assertInertia(fn (Assert $page) => $page
                ->where('consent.number', 1)
                ->where('consent.isCurrent', false)
                ->where('consent.replacedBy', 2)
                ->where('consent.ip', '10.0.0.1')
                ->where('consent.confirmedEmail', 'laura@example.com')
                ->where('consent.html', fn (string $html) => str_contains($html, 'Lo que aceptó Ana'))
                ->where('consent.acceptedAt', fn (?string $date) => $date !== null)
            );
    }

    public function test_publishing_requires_the_effective_date_placeholder(): void
    {
        $this->actingAsEditor()
            ->publishText('Sin fecha')
            ->assertSessionHasErrors('content');

        $this->assertNull(PrivacyPolicyVersion::current());
        Mail::assertNothingSent();
    }

    public function test_the_placeholder_becomes_the_publication_date_even_if_the_editor_escaped_it(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 15:00', 'America/Bogota'));

        $this->actingAsEditor()->publishText("Vigente desde el {{fecha\\_vigencia}}.\n\n## 1. Objetivo\n\nTexto.");

        $html = PrivacyPolicyVersion::current()->html();
        $this->assertStringContainsString('Vigente desde el 15 de diciembre de 2026.', $html);
        $this->assertStringNotContainsString('fecha', str_replace('Vigente desde el', '', $html));
    }

    public function test_publishing_needs_the_code_sent_to_the_publishers_email(): void
    {
        $this->actingAsEditor();

        $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto {{fecha_vigencia}}', 'declaration' => true, 'code' => '123456'])
            ->assertSessionHasErrors('code');
        $this->assertNull(PrivacyPolicyVersion::current());

        $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto {{fecha_vigencia}}'])->assertSessionHasNoErrors();
        Mail::assertSent(PrivacyPolicyCodeMail::class, fn (PrivacyPolicyCodeMail $mail) => $mail->hasTo('laura@example.com') && preg_match('/^\d{6}$/', $mail->code) === 1);
        $code = $this->lastCode();

        $this->get(route('admin.privacy-policy.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('pendingCode.email', 'laura@example.com')->where('hasDraft', true));

        // Without the declaration, no.
        $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto {{fecha_vigencia}}', 'code' => $code])
            ->assertSessionHasErrors('declaration');

        // Spaces or a dash in the typed code don't matter.
        $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto {{fecha_vigencia}}', 'declaration' => true, 'code' => substr($code, 0, 3).' '.substr($code, 3)])
            ->assertSessionHasNoErrors();

        $version = PrivacyPolicyVersion::current();
        $this->assertSame('laura@example.com', $version->confirmed_email);
        $this->assertSame(PrivacyPolicyVersion::DECLARATION, $version->declaration);
        $this->assertNotNull($version->published_ip);

        // A code is used once.
        $this->post(route('admin.privacy-policy.publish'), ['content' => 'Otro {{fecha_vigencia}}', 'declaration' => true, 'code' => $code])
            ->assertSessionHasErrors('code');
    }

    public function test_the_code_only_confirms_the_text_it_was_asked_for(): void
    {
        $this->actingAsEditor();
        $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto revisado {{fecha_vigencia}}']);

        $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto cambiado {{fecha_vigencia}}', 'declaration' => true, 'code' => $this->lastCode()])
            ->assertSessionHasErrors(['code' => 'El texto cambió después de pedir el código. Pide uno nuevo para confirmar este texto.']);

        $this->assertNull(PrivacyPolicyVersion::current());
    }

    public function test_five_wrong_codes_void_it(): void
    {
        $this->actingAsEditor();
        $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto {{fecha_vigencia}}']);
        $code = $this->lastCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto {{fecha_vigencia}}', 'declaration' => true, 'code' => $wrong])
            ->assertSessionHasErrors(['code' => 'El código no es correcto. Te quedan 4 intentos.']);

        foreach (range(2, 5) as $attempt) {
            $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto {{fecha_vigencia}}', 'declaration' => true, 'code' => $wrong]);
        }

        $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto {{fecha_vigencia}}', 'declaration' => true, 'code' => $code])
            ->assertSessionHasErrors('code');
        $this->assertNull(PrivacyPolicyVersion::current());
    }

    public function test_the_code_expires_after_ten_minutes(): void
    {
        $this->actingAsEditor();
        $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto {{fecha_vigencia}}']);
        $code = $this->lastCode();

        $this->travel(11)->minutes();

        $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto {{fecha_vigencia}}', 'declaration' => true, 'code' => $code])
            ->assertSessionHasErrors(['code' => 'El código venció o no se ha pedido. Pide uno nuevo.']);
    }

    public function test_without_an_email_no_code_can_be_sent(): void
    {
        $this->actingAs(AdminUser::factory()->withPermissions('privacy-policy.view', 'privacy-policy.update', 'privacy-policy.publish')->create(['email' => null]), 'admin');

        $this->get(route('admin.privacy-policy.edit'))->assertInertia(fn (Assert $page) => $page->where('hasEmail', false));
        $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto {{fecha_vigencia}}'])->assertSessionHasErrors('code');
        Mail::assertNothingSent();
    }

    public function test_the_audit_log_shows_what_changed_against_the_previous_version(): void
    {
        $this->actingAsEditor();
        $this->publishText("Vigente desde el {{fecha_vigencia}}.\n\nPárrafo que se queda.\n\nPárrafo viejo.");
        $this->publishText("Vigente desde el {{fecha_vigencia}}.\n\nPárrafo que se queda.\n\nPárrafo nuevo.");

        $log = Activity::where('event', 'published')->latest('id')->first();
        $this->assertSame(
            ['number' => 2, 'confirmed_email' => 'laura@example.com', 'declaration' => PrivacyPolicyVersion::DECLARATION],
            $log->attribute_changes['attributes'],
        );

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->get(route('admin.audit-logs.index', ['event' => 'published']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('days.0.logs.0.eventLabel', 'Publicó')
                ->where('days.0.logs.0.changes.0.field', 'Texto (frente a la v1)')
                ->where('days.0.logs.0.changes.0.long', true)
                ->where('days.0.logs.0.changes.0.before', fn (string $text) => str_contains($text, 'Párrafo viejo.'))
                ->where('days.0.logs.0.changes.0.after', fn (string $text) => str_contains($text, 'Párrafo nuevo.'))
            );
    }

    public function test_draft_edits_keep_their_whole_text_in_the_audit_log(): void
    {
        $long = str_repeat("Un párrafo largo de la política.\n\n", 40).'Final';
        $this->actingAsEditor()->put(route('admin.privacy-policy.update'), ['content' => $long]);

        $log = Activity::where('subject_type', 'privacy_policy_version')->latest('id')->first();
        $this->assertSame($long, $log->attribute_changes['attributes']['content']);
    }

    public function test_the_code_is_not_in_the_subject_or_preview(): void
    {
        $mail = new PrivacyPolicyCodeMail($this->editor(), '482915', 3);

        $this->assertStringNotContainsString('482915', $mail->envelope()->subject);
        $html = $mail->render();
        $this->assertStringContainsString('482915', $html);
        // The preheader (the preview line) comes before the card.
        $this->assertStringNotContainsString('482915', substr($html, 0, strpos($html, 'Confirmar publicación')));
        $mail->assertSeeInText('482915');
    }

    public function test_another_code_needs_a_minute_and_the_dialog_says_how_long(): void
    {
        $this->actingAsEditor();
        $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto {{fecha_vigencia}}'])->assertSessionHasNoErrors();

        $this->get(route('admin.privacy-policy.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('pendingCode.resendIn', fn (int $seconds) => $seconds > 50 && $seconds <= 60));

        $this->from(route('admin.privacy-policy.edit'))
            ->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto {{fecha_vigencia}}'])
            ->assertRedirect(route('admin.privacy-policy.edit'))
            ->assertSessionHasErrors('code');
        $this->assertMatchesRegularExpression('/^Espera \d+ segundos para pedir otro código\.$/', session('errors')->first('code'));
        Mail::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto {{fecha_vigencia}}'])->assertSessionHasNoErrors();
        Mail::assertSentCount(2);
    }

    public function test_past_five_codes_in_ten_minutes_it_asks_to_wait(): void
    {
        $this->actingAsEditor();

        foreach (range(1, 5) as $send) {
            $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto {{fecha_vigencia}}'])->assertSessionHasNoErrors();
            $this->travel(61)->seconds();
        }

        $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Texto {{fecha_vigencia}}'])
            ->assertSessionHasErrors('code');
        $this->assertMatchesRegularExpression('/^Pediste demasiados códigos\. Espera \d+ minutos? e inténtalo de nuevo\.$/', session('errors')->first('code'));
        Mail::assertSentCount(5);
    }

    public function test_past_ten_publish_attempts_in_ten_minutes_it_asks_to_wait(): void
    {
        $this->actingAsEditor();

        foreach (range(1, 10) as $attempt) {
            $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto {{fecha_vigencia}}', 'declaration' => true, 'code' => '123456']);
        }

        $this->post(route('admin.privacy-policy.publish'), ['content' => 'Texto {{fecha_vigencia}}', 'declaration' => true, 'code' => '123456'])
            ->assertSessionHasErrors('code');
        $this->assertMatchesRegularExpression('/^Demasiados intentos de publicar\. Espera \d+ minutos? e inténtalo de nuevo\.$/', session('errors')->first('code'));
    }

    public function test_withdrawing_keeps_the_version_and_leaves_no_policy_in_force(): void
    {
        $this->actingAsEditor();
        $this->publishText('Texto {{fecha_vigencia}}');
        $version = PrivacyPolicyVersion::current();

        $this->withdrawCurrent()
            ->assertRedirect(route('admin.privacy-policy.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('admin.status', 'Se retiró la versión 1. No hay política vigente y el formulario de contacto está cerrado hasta que se publique una nueva.');

        $version->refresh();
        $this->assertTrue($version->isWithdrawn());
        $this->assertSame('Laura', $version->withdrawn_by_name);
        $this->assertSame('Se publicó con un error en el NIT', $version->withdrawal_reason);
        $this->assertSame('laura@example.com', $version->withdrawal_confirmed_email);
        $this->assertSame(PrivacyPolicyVersion::WITHDRAWAL_DECLARATION, $version->withdrawal_declaration);
        $this->assertSame('Texto {{fecha_vigencia}}', $version->content);
        $this->assertNull(PrivacyPolicyVersion::current());
        $this->assertSame(1, PrivacyPolicyVersion::published()->count());
        $this->get(route('site.privacy-policy'))->assertNotFound();

        Mail::assertSent(PrivacyPolicyCodeMail::class, fn (PrivacyPolicyCodeMail $mail) => $mail->action === PolicyPublishCode::WITHDRAW
            && $mail->envelope()->subject === 'Tu código para retirar la política de datos');

        $log = Activity::where('event', 'withdrawn')->sole();
        $this->assertSame('Laura', $log->causer->name);
        $this->assertSame('Se publicó con un error en el NIT', $log->attribute_changes['attributes']['withdrawal_reason']);

        $this->get(route('admin.privacy-policy.index'))->assertInertia(fn (Assert $page) => $page
            ->where('current', null)
            ->where('withdrawn.number', 1)
            ->where('withdrawn.withdrawalReason', 'Se publicó con un error en el NIT')
            ->where('versions.0.withdrawnBy', 'Laura')
            ->where('versions.0.isCurrent', false)
        );
    }

    public function test_withdrawing_needs_a_reason_the_declaration_and_the_code(): void
    {
        $this->actingAsEditor();
        $this->publishText('Texto {{fecha_vigencia}}');
        $this->travel(61)->seconds();

        $this->post(route('admin.privacy-policy.send-withdraw-code'), ['declaration' => true])->assertSessionHasErrors('reason');
        $this->post(route('admin.privacy-policy.send-withdraw-code'), ['reason' => 'Motivo'])->assertSessionHasErrors('declaration');
        $this->post(route('admin.privacy-policy.withdraw'), ['reason' => 'Motivo', 'declaration' => true, 'code' => '123456'])->assertSessionHasErrors('code');

        // A publish code does not withdraw.
        $this->post(route('admin.privacy-policy.send-code'), ['content' => 'Otro {{fecha_vigencia}}']);
        $this->post(route('admin.privacy-policy.withdraw'), ['reason' => 'Motivo', 'declaration' => true, 'code' => $this->lastCode()])->assertSessionHasErrors('code');

        $this->assertNotNull(PrivacyPolicyVersion::current());
    }

    public function test_a_withdraw_code_stops_working_if_another_version_is_published(): void
    {
        $this->actingAsEditor();
        $this->publishText('Uno {{fecha_vigencia}}');
        $this->travel(61)->seconds();
        $this->post(route('admin.privacy-policy.send-withdraw-code'), ['reason' => 'Motivo', 'declaration' => true]);
        $code = $this->lastCode();

        $this->publishText('Dos {{fecha_vigencia}}');

        $this->post(route('admin.privacy-policy.withdraw'), ['reason' => 'Motivo', 'declaration' => true, 'code' => $code])
            ->assertSessionHasErrors(['code' => 'La versión vigente cambió después de pedir el código. Pide uno nuevo.']);
        $this->assertSame(2, PrivacyPolicyVersion::current()->number);
    }

    public function test_without_a_version_in_force_there_is_nothing_to_withdraw(): void
    {
        $this->actingAsEditor()
            ->post(route('admin.privacy-policy.send-withdraw-code'), ['reason' => 'Motivo', 'declaration' => true])
            ->assertSessionHasErrors(['code' => 'No hay una versión vigente que retirar.']);
        Mail::assertNothingSent();
    }

    public function test_a_withdrawn_version_cannot_change_again_and_a_new_one_can_be_published(): void
    {
        $this->actingAsEditor();
        $this->publishText('Uno {{fecha_vigencia}}');
        $this->withdrawCurrent();
        $version = PrivacyPolicyVersion::published()->sole();

        try {
            $version->forceFill(['withdrawal_reason' => 'Otro motivo'])->save();
            $this->fail('A withdrawn version was changed.');
        } catch (LogicException) {
            $this->assertSame('Se publicó con un error en el NIT', $version->fresh()->withdrawal_reason);
        }

        $this->publishText('Corregida {{fecha_vigencia}}')->assertSessionHasNoErrors();
        $this->assertSame(2, PrivacyPolicyVersion::current()->number);
        $this->assertTrue(PrivacyPolicyVersion::firstWhere('number', 1)->isWithdrawn());
    }

    public function test_view_only_cannot_withdraw(): void
    {
        $this->publishDirectly();
        $this->actingAs(AdminUser::factory()->withPermissions('privacy-policy.view', 'privacy-policy.update')->create(['email' => 'v@example.com']), 'admin');

        $this->postJson(route('admin.privacy-policy.send-withdraw-code'), ['reason' => 'x', 'declaration' => true])->assertForbidden();
        $this->postJson(route('admin.privacy-policy.withdraw'), ['reason' => 'x', 'declaration' => true, 'code' => '123456'])->assertForbidden();
        $this->assertNotNull(PrivacyPolicyVersion::current());
    }

    public function test_after_withdrawing_editing_starts_from_the_withdrawn_text(): void
    {
        $this->actingAsEditor();
        $this->publishText('Uno {{fecha_vigencia}}');
        $this->publishText('Dos {{fecha_vigencia}}');
        $this->withdrawCurrent();

        $this->get(route('admin.privacy-policy.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('content', 'Dos {{fecha_vigencia}}')
            ->where('baseNumber', 2)
            ->where('baseWithdrawn', true)
            ->where('nextNumber', 3)
        );

        // The same text can go out again, as a new version.
        $this->publishText('Dos {{fecha_vigencia}}')->assertSessionHasNoErrors();
        $this->assertSame(3, PrivacyPolicyVersion::current()->number);
    }

    public function test_the_withdraw_dialog_keeps_a_code_already_sent(): void
    {
        $this->actingAsEditor();
        $this->publishText('Uno {{fecha_vigencia}}');
        $this->travel(61)->seconds();
        $this->post(route('admin.privacy-policy.send-withdraw-code'), ['reason' => 'Motivo', 'declaration' => true]);

        $this->get(route('admin.privacy-policy.index'))->assertInertia(fn (Assert $page) => $page
            ->where('pendingCode.email', 'laura@example.com')
            ->where('withdrawalDeclaration', PrivacyPolicyVersion::WITHDRAWAL_DECLARATION)
        );
    }
}
