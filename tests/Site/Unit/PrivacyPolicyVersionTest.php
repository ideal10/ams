<?php

namespace Tests\Site\Unit;

use App\Models\AdminUser;
use App\Site\Models\ContactMessage;
use App\Site\Models\PrivacyPolicyVersion;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * The data policy as immutable versions (ported from ideal-10.com's
 * PrivacyPolicyTest, model level): publishing creates the next version,
 * published versions never change except for being withdrawn once.
 */
class PrivacyPolicyVersionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): AdminUser
    {
        return AdminUser::factory()->create(['name' => 'Laura']);
    }

    private function publish(string $content, ?AdminUser $user = null, ?string $email = null): PrivacyPolicyVersion
    {
        return PrivacyPolicyVersion::publish(PrivacyPolicyVersion::create(['content' => $content]), $user ?? $this->admin(), $email, '10.0.0.1');
    }

    public function test_it_starts_empty(): void
    {
        $this->assertNull(PrivacyPolicyVersion::current());
        $this->assertNull(PrivacyPolicyVersion::latest());
        $this->assertNull(PrivacyPolicyVersion::draft());
    }

    public function test_a_draft_is_not_published(): void
    {
        $draft = PrivacyPolicyVersion::create(['content' => 'Borrador']);

        $this->assertFalse($draft->isPublished());
        $this->assertTrue($draft->is(PrivacyPolicyVersion::draft()));
        $this->assertNull(PrivacyPolicyVersion::current());
        $this->assertSame('Borrador', $draft->label());
    }

    public function test_publishing_creates_numbered_versions_and_keeps_the_old_ones(): void
    {
        $admin = $this->admin();
        $first = $this->publish('Uno', $admin, 'laura@example.com');
        $second = $this->publish('Dos', $admin);

        $this->assertSame(1, $first->number);
        $this->assertSame(2, $second->number);
        $this->assertTrue($second->is(PrivacyPolicyVersion::current()));
        $this->assertNull(PrivacyPolicyVersion::draft());
        $this->assertSame('Laura', $first->published_by_name);
        $this->assertSame($admin->id, $first->published_by_id);
        $this->assertSame(PrivacyPolicyVersion::DECLARATION, $first->declaration);
        $this->assertSame('laura@example.com', $first->confirmed_email);
        $this->assertNull($second->declaration);
        $this->assertSame('10.0.0.1', $first->published_ip);
        $this->assertTrue($first->successor()->is($second));
        $this->assertTrue($second->predecessor()->is($first));
        $this->assertNull($first->predecessor());
        $this->assertSame('Versión 2', $second->label());
    }

    public function test_a_published_version_cannot_be_changed_or_deleted(): void
    {
        $version = $this->publish('Texto');

        try {
            $version->update(['content' => 'Otro']);
            $this->fail('A published version was changed.');
        } catch (LogicException) {
            $this->assertSame('Texto', $version->fresh()->content);
        }

        $this->expectException(LogicException::class);
        $version->delete();
    }

    public function test_the_draft_can_be_discarded(): void
    {
        PrivacyPolicyVersion::create(['content' => 'Borrador'])->delete();

        $this->assertSame(0, PrivacyPolicyVersion::count());
    }

    public function test_withdrawing_keeps_the_version_and_leaves_no_policy_in_force(): void
    {
        $version = $this->publish('Texto');

        $version->withdraw($this->admin(), 'Se publicó con un error en el NIT', 'laura@example.com', '10.0.0.2');

        $version->refresh();
        $this->assertTrue($version->isWithdrawn());
        $this->assertSame('Laura', $version->withdrawn_by_name);
        $this->assertSame('Se publicó con un error en el NIT', $version->withdrawal_reason);
        $this->assertSame(PrivacyPolicyVersion::WITHDRAWAL_DECLARATION, $version->withdrawal_declaration);
        $this->assertSame('laura@example.com', $version->withdrawal_confirmed_email);
        $this->assertSame('Texto', $version->content);
        $this->assertNull(PrivacyPolicyVersion::current());
        $this->assertTrue($version->is(PrivacyPolicyVersion::latest()));
    }

    public function test_a_withdrawn_version_cannot_change_again_and_a_new_one_can_be_published(): void
    {
        $version = $this->publish('Uno');
        $version->withdraw($this->admin(), 'Motivo', 'laura@example.com');

        try {
            $version->forceFill(['withdrawal_reason' => 'Otro motivo'])->save();
            $this->fail('A withdrawn version was changed.');
        } catch (LogicException) {
            $this->assertSame('Motivo', $version->fresh()->withdrawal_reason);
        }

        $this->assertSame(2, $this->publish('Corregida')->number);
        $this->assertSame(2, PrivacyPolicyVersion::current()->number);
        $this->assertTrue(PrivacyPolicyVersion::firstWhere('number', 1)->isWithdrawn());
    }

    public function test_lifetime_tells_when_each_version_was_in_force(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 20:00', 'UTC'));
        $first = $this->publish('Uno');
        $this->travel(1)->day();
        $second = $this->publish('Dos');
        $this->travel(1)->day();
        $second->withdraw($this->admin(), 'Motivo', 'laura@example.com');

        $first = $first->lifetime();
        $this->assertSame('15/12/2026 15:00', $first['publishedAt']);
        $this->assertFalse($first['isCurrent']);
        $this->assertSame(2, $first['replacedBy']);
        $this->assertSame('16/12/2026 15:00', $first['replacedAt']);

        $second = $second->fresh()->lifetime();
        $this->assertFalse($second['isCurrent']);
        $this->assertSame('17/12/2026 15:00', $second['withdrawnAt']);
        $this->assertSame('Motivo', $second['withdrawalReason']);
        $this->assertNull($second['replacedBy']);

        $this->assertTrue($this->publish('Tres')->lifetime()['isCurrent']);
    }

    public function test_the_placeholder_becomes_the_publication_date_even_if_the_editor_escaped_it(): void
    {
        $this->assertTrue(PrivacyPolicyVersion::hasDatePlaceholder('Desde el {{ fecha_vigencia }}'));
        $this->assertTrue(PrivacyPolicyVersion::hasDatePlaceholder('Desde el {{fecha\\_vigencia}}'));
        $this->assertFalse(PrivacyPolicyVersion::hasDatePlaceholder('Sin fecha'));

        $this->travelTo(Carbon::parse('2026-12-15 20:00', 'UTC'));
        $html = $this->publish("Vigente desde el {{fecha\\_vigencia}}.\n\n## 1. Objetivo\n\n<script>x</script>Texto.")->html();

        $this->assertStringContainsString('Vigente desde el 15 de diciembre de 2026.', $html);
        $this->assertStringContainsString('<h2>1. Objetivo</h2>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('[fecha de publicación]', PrivacyPolicyVersion::create(['content' => PrivacyPolicyVersion::DATE_PLACEHOLDER])->html());
    }

    public function test_draft_edits_keep_their_whole_text_in_the_audit_log(): void
    {
        $long = str_repeat('Texto largo de la política. ', 500);
        $draft = PrivacyPolicyVersion::create(['content' => 'Corto']);

        $draft->update(['content' => $long]);

        $activity = Activity::forSubject($draft)->where('event', 'updated')->sole();
        $this->assertSame($long, $activity->attribute_changes['attributes']['content']);
        $this->assertSame('site_content', $activity->log_name);
    }

    public function test_publishing_and_withdrawing_log_one_activity_each_by_the_admin(): void
    {
        $admin = $this->admin();
        $version = PrivacyPolicyVersion::create(['content' => 'Texto']);
        Activity::query()->delete();

        PrivacyPolicyVersion::publish($version, $admin, 'laura@example.com');
        $version->withdraw($admin, 'Motivo', 'laura@example.com');

        $this->assertSame(['published', 'withdrawn'], Activity::forSubject($version)->orderBy('id')->pluck('event')->all());

        $published = Activity::where('event', 'published')->sole();
        $this->assertTrue($published->causer->is($admin));
        $this->assertSame(1, $published->attribute_changes['attributes']['number']);
        $this->assertSame(PrivacyPolicyVersion::DECLARATION, $published->attribute_changes['attributes']['declaration']);

        $withdrawn = Activity::where('event', 'withdrawn')->sole();
        $this->assertSame('Motivo', $withdrawn->attribute_changes['attributes']['withdrawal_reason']);
        $this->assertNull($withdrawn->attribute_changes['old']['withdrawal_reason']);
    }

    public function test_a_version_accepted_by_messages_cannot_be_removed_from_the_database(): void
    {
        $version = PrivacyPolicyVersion::factory()->published()->create();
        ContactMessage::factory()->acceptingPolicy($version)->create();

        $this->assertSame(1, $version->contactMessages()->count());

        $this->expectException(QueryException::class);
        PrivacyPolicyVersion::query()->whereKey($version->id)->delete();
    }

    public function test_deleting_the_admin_who_published_keeps_the_name(): void
    {
        $admin = $this->admin();
        $version = $this->publish('Texto', $admin);

        $admin->delete();

        $version->refresh();
        $this->assertNull($version->published_by_id);
        $this->assertSame('Laura', $version->published_by_name);
    }

    public function test_factory_states(): void
    {
        $this->assertFalse(PrivacyPolicyVersion::factory()->draft()->create()->isPublished());
        $published = PrivacyPolicyVersion::factory()->published()->create();
        $withdrawn = PrivacyPolicyVersion::factory()->withdrawn()->create();

        $this->assertSame(1, $published->number);
        $this->assertSame(2, $withdrawn->number);
        $this->assertTrue($withdrawn->isWithdrawn());
        $this->assertNull(PrivacyPolicyVersion::current());
    }
}
