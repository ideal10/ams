<?php

namespace Tests\Site\Feature;

use App\Mail\ContactMessageMail;
use App\Models\AdminUser;
use App\Site\Models\ContactMessage;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Models\SupportPhone;
use App\Site\Support\ContactSpamFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The contact form stores each message for the Admin, with the data policy
 * version its sender accepted, and mails it to whoever may be notified.
 * Spam gets the same thanks but is neither stored nor mailed.
 */
class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        // Without a policy in force the form is closed (tested below).
        $this->publishPolicy();
    }

    /**
     * A form opened a minute ago, as a person would send it, accepting the policy in force.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function valid(array $overrides = []): array
    {
        return $overrides + [
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'entidad' => 'Alcaldía de ejemplo',
            'telefono' => '320 000 0000',
            'email' => 'ana@example.com',
            'message' => 'Necesitamos soporte para presupuesto. Ver https://alcaldia.gov.co',
            'form_token' => Crypt::encryptString((string) now()->subMinute()->timestamp),
            'privacy' => '1',
            'privacy_version' => PrivacyPolicyVersion::current()->number ?? 1,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(array $data): TestResponse
    {
        return $this->from(route('site.contact'))->post(route('site.contact.store'), $data);
    }

    /** Answered like a real message, but nothing stored or mailed. */
    private function assertDiscarded(TestResponse $response): void
    {
        $response->assertRedirect(route('site.contact'))->assertSessionHas('site.success')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingQueued();
    }

    private function publishPolicy(string $content = 'Política v1 {{fecha_vigencia}}'): PrivacyPolicyVersion
    {
        $draft = PrivacyPolicyVersion::draft() ?? new PrivacyPolicyVersion;
        $draft->fill(['content' => $content])->save();

        return PrivacyPolicyVersion::publish($draft, AdminUser::factory()->create());
    }

    public function test_the_page_lists_only_the_active_phones_and_has_a_form_token_and_the_policy_version(): void
    {
        SupportPhone::factory()->create();
        SupportPhone::factory()->inactive()->create();

        $this->get(route('site.contact'))->assertInertia(fn (Assert $page) => $page
            ->component('Contact')
            ->has('phones', 1)
            ->where('formToken', fn (mixed $token) => is_string($token) && $token !== '')
            ->where('privacyVersion', 1)
            ->where('hasPrivacyPolicy', true)
        );
    }

    public function test_a_valid_message_is_stored_with_its_consent(): void
    {
        $policy = PrivacyPolicyVersion::current();

        $this->send($this->valid())
            ->assertRedirect(route('site.contact'))
            ->assertSessionHas('site.success', 'Gracias por escribirnos. Te contactaremos pronto.')
            ->assertSessionHasNoErrors();

        $message = ContactMessage::sole();
        $this->assertSame(
            ['Ana', 'Pérez', 'Alcaldía de ejemplo', '320 000 0000', 'ana@example.com'],
            [$message->first_name, $message->last_name, $message->organization, $message->phone, $message->email],
        );
        $this->assertFalse($message->isRead());
        $this->assertSame($policy->id, $message->privacy_policy_version_id);
        $this->assertNotNull($message->privacy_accepted_at);
        $this->assertNotNull($message->ip_address);
    }

    public function test_the_thank_you_message_is_shown_after_sending(): void
    {
        $this->withSession(['site.success' => 'Gracias por escribirnos. Te contactaremos pronto.'])
            ->get(route('site.contact'))
            ->assertInertia(fn (Assert $page) => $page->where('flash.success', 'Gracias por escribirnos. Te contactaremos pronto.'));
    }

    public function test_the_mail_goes_to_admins_who_may_be_notified(): void
    {
        $notified = AdminUser::factory()->withEmail('notificada@example.com')->withPermissions('contact-messages.view', 'contact-messages.notify')->create();
        $superAdmin = AdminUser::factory()->withEmail('super@example.com')->superAdmin()->create();
        AdminUser::factory()->withEmail('solo-lee@example.com')->withPermissions('contact-messages.view')->create();
        AdminUser::factory()->withEmail('otra@example.com')->withPermissions('services.view')->create();
        AdminUser::factory()->withPermissions('contact-messages.view', 'contact-messages.notify')->create(['email' => null]);

        $this->send($this->valid());

        Mail::assertQueued(ContactMessageMail::class, 2);
        Mail::assertQueued(ContactMessageMail::class, fn (ContactMessageMail $mail) => $mail->hasTo($notified->email) && $mail->hasReplyTo('ana@example.com'));
        Mail::assertQueued(ContactMessageMail::class, fn (ContactMessageMail $mail) => $mail->hasTo($superAdmin->email));
        Mail::assertNotQueued(ContactMessageMail::class, fn (ContactMessageMail $mail) => $mail->hasTo('solo-lee@example.com') || $mail->hasTo('otra@example.com'));
    }

    public function test_the_mail_shows_the_message_escaped_with_a_link_to_the_panel(): void
    {
        $user = AdminUser::factory()->create(['name' => 'Laura']);
        $message = ContactMessage::factory()->acceptingPolicy(PrivacyPolicyVersion::current())->create([
            'organization' => 'Alcaldía de ejemplo',
            'email' => 'ana@example.com',
            'message' => '<script>alert(1)</script> Hola',
        ]);

        $mail = new ContactMessageMail($message, $user);

        $mail->assertHasReplyTo('ana@example.com');
        $mail->assertHasSubject('Nuevo mensaje de contacto: Alcaldía de ejemplo');
        $mail->assertSeeInHtml('&lt;script&gt;', false);
        $mail->assertDontSeeInHtml('<script>alert(1)</script>', false);
        $mail->assertSeeInHtml(route('admin.contact-messages.show', $message), false);
        $mail->assertSeeInHtml('Autorizó su tratamiento (política v1)');
        $mail->assertSeeInText('Laura');
    }

    public function test_required_fields_and_email_are_validated(): void
    {
        $this->send(['email' => 'no-es-correo'])
            ->assertRedirect(route('site.contact'))
            ->assertSessionHasErrors(['nombre', 'apellido', 'entidad', 'telefono', 'email'])
            ->assertSessionDoesntHaveErrors('message');
    }

    public function test_bots_filling_the_hidden_field_are_rejected(): void
    {
        $this->send($this->valid(['website' => 'http://spam.example']))
            ->assertSessionHasErrors('website');

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_a_form_sent_too_fast_is_discarded(): void
    {
        $this->assertDiscarded($this->send($this->valid(['form_token' => ContactSpamFilter::token()])));
    }

    public function test_a_missing_or_forged_token_is_discarded(): void
    {
        $data = $this->valid();
        unset($data['form_token']);
        $this->assertDiscarded($this->send($data));

        $this->assertDiscarded($this->send($this->valid(['form_token' => 'not-a-real-token'])));
    }

    public function test_messages_with_many_links_or_markup_or_names_without_letters_are_discarded(): void
    {
        $this->assertDiscarded($this->send($this->valid(['email' => 'a@example.com', 'message' => 'Buy http://a.example http://b.example www.c.example'])));
        $this->assertDiscarded($this->send($this->valid(['email' => 'b@example.com', 'message' => 'Hola <a href="http://x.example">aquí</a>'])));
        $this->assertDiscarded($this->send($this->valid(['email' => 'c@example.com', 'message' => '[url=http://x.example]oferta[/url]'])));
        $this->assertDiscarded($this->send($this->valid(['email' => 'd@example.com', 'nombre' => '12345'])));
        $this->assertDiscarded($this->send($this->valid(['email' => 'e@example.com', 'entidad' => 'http://spam.example'])));
    }

    public function test_an_old_token_is_still_accepted(): void
    {
        $this->send($this->valid(['form_token' => Crypt::encryptString((string) now()->subDays(3)->timestamp)]));

        $this->assertDatabaseCount('contact_messages', 1);
    }

    public function test_one_ip_can_send_at_most_five_messages_a_minute(): void
    {
        foreach (range(1, 5) as $i) {
            $this->send($this->valid(['email' => "persona{$i}@example.com"]))->assertSessionHasNoErrors();
        }

        $this->send($this->valid(['email' => 'otra@example.com']))
            ->assertRedirect(route('site.contact'))
            ->assertSessionHasErrors(['form' => 'Recibimos demasiados mensajes desde aquí. Vuelve a intentarlo más tarde o escríbenos por WhatsApp.']);
        $this->assertDatabaseCount('contact_messages', 5);
    }

    public function test_one_ip_can_send_at_most_ten_messages_an_hour(): void
    {
        foreach (range(1, 10) as $i) {
            $this->send($this->valid(['email' => "persona{$i}@example.com"]))->assertSessionHasNoErrors();

            if ($i % 5 === 0) {
                $this->travel(61)->seconds(); // past the per-minute limit
            }
        }

        $this->send($this->valid(['email' => 'otra@example.com']))->assertSessionHasErrors('form');
        $this->assertDatabaseCount('contact_messages', 10);
    }

    public function test_one_email_can_send_at_most_three_messages_a_day(): void
    {
        foreach (range(1, 3) as $i) {
            $this->send($this->valid())->assertSessionHasNoErrors();
        }

        $this->send($this->valid())->assertSessionHasErrors('form');
        $this->assertDatabaseCount('contact_messages', 3);
    }

    public function test_consent_is_required(): void
    {
        $this->send(array_diff_key($this->valid(), ['privacy' => 1, 'privacy_version' => 1]))
            ->assertSessionHasErrors([
                'privacy' => 'Para enviar el mensaje debes autorizar el tratamiento de tus datos personales.',
                'privacy_version',
            ]);
        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_without_a_policy_in_force_the_form_is_closed(): void
    {
        $data = $this->valid();
        PrivacyPolicyVersion::current()->withdraw(AdminUser::factory()->create(), 'Error en el NIT', 'admin@example.com');

        $this->get(route('site.contact'))->assertInertia(fn (Assert $page) => $page
            ->where('privacyVersion', null)
            ->where('hasPrivacyPolicy', false)
        );

        // Sent anyway (a page opened before): refused, nothing stored or mailed.
        $this->send($data)->assertSessionHasErrors(['form' => 'El formulario no está disponible en este momento. Escríbenos por WhatsApp o llámanos.']);
        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingQueued();
    }

    public function test_a_withdrawn_version_is_not_valid_consent_after_a_new_one(): void
    {
        $data = $this->valid(); // the page showed v1
        PrivacyPolicyVersion::current()->withdraw(AdminUser::factory()->create(), 'Error', 'admin@example.com');
        $this->publishPolicy('Política corregida {{fecha_vigencia}}');

        $this->send($data)->assertSessionHasErrors('privacy_version');
        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_a_form_opened_before_a_new_version_records_the_version_it_showed(): void
    {
        $v1 = PrivacyPolicyVersion::current();
        $this->publishPolicy('Texto 2 {{fecha_vigencia}}');

        $this->send($this->valid(['privacy_version' => 1]))->assertSessionHasNoErrors();

        $this->assertSame($v1->id, ContactMessage::sole()->privacy_policy_version_id);
    }

    public function test_an_unpublished_version_number_is_rejected(): void
    {
        $this->send($this->valid(['privacy_version' => 7]))->assertSessionHasErrors('privacy_version');
        $this->assertDatabaseCount('contact_messages', 0);
    }
}
