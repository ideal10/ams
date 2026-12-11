<?php

namespace Tests\Site\Unit;

use App\Models\AdminUser;
use App\Site\Models\ContactMessage;
use App\Site\Models\PrivacyPolicyVersion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ContactMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_unread_scope_and_read_state(): void
    {
        $unread = ContactMessage::factory()->unread()->create();
        $read = ContactMessage::factory()->read()->create();

        $this->assertSame([$unread->id], ContactMessage::unread()->pluck('id')->all());
        $this->assertTrue($read->isRead());
        $this->assertFalse($unread->isRead());
    }

    public function test_full_name_and_accepted_policy_version(): void
    {
        $version = PrivacyPolicyVersion::factory()->published()->create();
        $message = ContactMessage::factory()->acceptingPolicy($version)->create(['first_name' => 'Ana', 'last_name' => 'Gómez']);

        $this->assertSame('Ana Gómez', $message->fullName());
        $this->assertTrue($message->privacyPolicyVersion->is($version));
        $this->assertNotNull($message->privacy_accepted_at);
        $this->assertNull(ContactMessage::factory()->create()->privacyPolicyVersion);
    }

    public function test_messages_are_not_audited(): void
    {
        $message = ContactMessage::factory()->create();
        $message->update(['read_at' => now()]);

        $this->assertSame(0, Activity::where('subject_type', 'contact_message')->count());
    }

    public function test_recipients_are_admins_with_an_email_who_may_be_notified(): void
    {
        $notified = AdminUser::factory()->withEmail('notificada@example.com')->withPermissions('contact-messages.view', 'contact-messages.notify')->create();
        $superAdmin = AdminUser::factory()->withEmail('super@example.com')->superAdmin()->create();
        AdminUser::factory()->withPermissions('contact-messages.notify')->create();
        AdminUser::factory()->withEmail('solo-lee@example.com')->withPermissions('contact-messages.view')->create();
        AdminUser::factory()->withEmail('sin-rol@example.com')->create();

        $this->assertEqualsCanonicalizing(
            [$notified->id, $superAdmin->id],
            ContactMessage::recipients()->pluck('id')->all(),
        );
    }

    public function test_deletion_is_logged_without_the_senders_personal_data(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 20:00', 'UTC'));
        $admin = AdminUser::factory()->superAdmin()->create();
        $message = ContactMessage::factory()->create([
            'first_name' => 'Ana', 'last_name' => 'Gómez', 'organization' => 'Alcaldía de Cubarral',
            'email' => 'ana@example.com', 'phone' => '3001234567', 'message' => 'Hola',
        ]);
        $this->actingAs($admin, 'admin');

        $message->deleteWithAuditTrail();

        $this->assertModelMissing($message);
        $activity = Activity::where('event', 'deleted')->where('subject_type', 'contact_message')->sole();
        $logged = json_encode($activity->attributesToArray());
        $this->assertSame($message->id, (int) $activity->subject_id);
        $this->assertTrue($activity->causer->is($admin));
        $this->assertSame(
            ['id' => $message->id, 'organization' => 'Alcaldía de Cubarral', 'received_at' => '15/12/2026 15:00'],
            $activity->properties->only(['id', 'organization', 'received_at'])->all(),
        );

        foreach (['Ana', 'Gómez', 'ana@example.com', '3001234567', 'Hola'] as $personal) {
            $this->assertStringNotContainsString($personal, $logged);
        }
    }
}
