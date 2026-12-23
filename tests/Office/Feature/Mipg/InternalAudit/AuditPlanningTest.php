<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Office\Enums\Authorization\RoleName;
use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Models\Mipg\InternalAudit\AuditRisk;
use App\Office\Models\Mipg\InternalAudit\AuditTest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\InternalAudit\AuditPlanWriter;
use Illuminate\Testing\TestResponse;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

class AuditPlanningTest extends TenantTestCase
{
    use BuildsInternalAudit;

    private const array STRONG = ['responsible' => 'suitable', 'periodicity' => 'defined', 'documentation' => 'documented', 'kind' => 'preventive', 'automation' => 'manual'];

    private OfficeUser $head;

    private OfficeUser $auditor;

    private OfficeUser $other;

    private OfficeUser $auditee;

    private InternalAudit $audit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOfInternalAudit();
        $this->auditor = $this->actingAsRole(RoleName::InternalAuditor, '300');
        $this->other = $this->actingAsRole(RoleName::InternalAuditor);
        $this->auditee = $this->actingAsRole(RoleName::Auditee, '200');
        $this->head = $this->actingAsRole(RoleName::InternalAuditHead, '100');
        $this->audit = $this->openAudit([$this->auditor]);
    }

    public function test_it_takes_the_unit_and_the_dates_of_the_plan_and_opens_once(): void
    {
        $this->assertSame(['2026-001', 'Auditoría a Tesorería', 'Tesorería', 'LUIS DIAZ', '2026-04-30'], [$this->audit->number, $this->audit->title, $this->audit->unit_name, $this->audit->auditee_name, $this->audit->ends_on->toDateString()]);
        $open = fn (): TestResponse => $this->postJson(route('office.mipg.internal_audit.audits.store'), ['activity' => $this->audit->internal_audit_plan_activity_id, 'team' => [$this->auditor->id]]);
        $open()->assertUnprocessable();
        // Nor does the plan drop what is being audited.
        $this->assertRefused('ya tiene una auditoría abierta', fn () => app(AuditPlanWriter::class)->removeActivity($this->audit->activity->plan, $this->audit->activity, 'Ya no'));

        $this->post_('annul', ['reason' => 'Cambió la unidad'])->assertOk();
        $open()->assertOk()->assertJsonPath('id', '2026-002');
    }

    public function test_the_team_is_of_auditors_and_never_who_is_audited(): void
    {
        $this->put_('team', ['team' => [$this->auditee->id]])->assertUnprocessable();
        $this->put_('team', ['team' => [$this->other->id, $this->auditor->id]])->assertOk();
        $this->assertSame([$this->other->id, true], [$this->audit->members()->first()->office_user_id, $this->audit->members()->first()->is_lead]);

        $this->put_('plan', self::planning(['auditee' => '300', 'delegate' => '']))->assertOk();
        $this->put_('team', ['team' => [$this->auditor->id]])->assertUnprocessable()->assertJsonPath('error', 'Quien responde por la unidad no puede ser parte del equipo auditor.');
    }

    public function test_only_its_team_and_the_head_change_it(): void
    {
        $this->actingAs($this->other, 'office');
        $this->put_('plan', self::planning())->assertUnprocessable()->assertJsonPath('error', fn (string $error): bool => str_starts_with($error, 'Solo lo pueden hacer el equipo'));
        $this->get($this->url('show'))->assertOk()->assertInertia(fn ($page) => $page->where('canWork', false));

        $this->actingAs($this->auditor, 'office');
        $this->put_('plan', self::planning())->assertOk();
        $this->put_('team', ['team' => [$this->auditor->id]])->assertForbidden();
        $this->post_('approve_programme')->assertForbidden();
        $this->assertSame('EVA RUIZ', $this->audit->refresh()->delegate_name);
    }

    public function test_the_design_of_a_control_decides_what_is_tested(): void
    {
        $this->actingAs($this->auditor, 'office');
        $this->post_('store_risk', self::risk(['control' => 'Conciliación', 'design' => ['responsible' => 'suitable']]))->assertUnprocessable();
        $this->post_('store_risk', self::risk(['control' => 'Conciliación', 'design' => self::STRONG]))->assertOk();
        $this->post_('store_risk', self::risk(['control' => 'Arqueo', 'design' => ['responsible' => 'none', 'periodicity' => 'undefined', 'documentation' => 'undocumented', 'kind' => 'corrective', 'automation' => 'manual']]))->assertOk();
        [$strong, $weak] = AuditRisk::query()->orderBy('number')->get()->all();
        $this->assertSame([90, 35], [$strong->design_rating, $weak->design_rating]);

        $this->post_('store_test', self::testData($this->auditor, ['kind' => 'operation', 'risk' => $weak->id]))->assertUnprocessable()->assertJsonPath('error', fn (string $error): bool => str_contains($error, '70 o más'));
        $this->post_('store_test', self::testData($this->auditor, ['kind' => 'operation']))->assertUnprocessable();
        $this->post_('store_test', self::testData($this->auditor, ['kind' => 'operation', 'risk' => $strong->id]))->assertOk();
        $this->post_('store_test', self::testData($this->auditor, ['risk' => $weak->id]))->assertOk();
        $this->deleteJson($this->url('delete_risk', ['risk' => $weak->id]))->assertUnprocessable();
    }

    public function test_a_sample_is_explained_and_the_test_has_somebody_of_the_team(): void
    {
        $this->post_('store_test', self::testData($this->auditor, ['sampling' => 'judgement', 'population' => '300 recibos']))->assertUnprocessable()->assertJsonPath('error', 'Diga la población, la muestra y por qué se escogió.');
        $this->post_('store_test', self::testData($this->other))->assertUnprocessable()->assertJsonPath('error', 'El auditor asignado no es del equipo.');
        $this->post_('store_test', self::testData($this->auditor, ['sampling' => 'judgement', 'population' => '300 recibos', 'sample' => '30', 'sampling_reason' => 'Los mayores']))->assertOk();
        $this->put_('team', ['team' => [$this->other->id]])->assertUnprocessable()->assertJsonPath('error', fn (string $error): bool => str_contains($error, 'pruebas asignadas'));
    }

    public function test_the_execution_begins_with_everything_signed(): void
    {
        $approve = fn (string $error): TestResponse => $this->actingAs($this->head, 'office')->post_('approve_programme')->assertUnprocessable()->assertJsonPath('error', fn (string $found): bool => str_contains($found, $error));

        $approve('Falta el responsable');
        $this->post_('sign_commitment')->assertUnprocessable();
        $this->put_('plan', self::planning())->assertOk();
        $approve('no tiene pruebas');
        $this->post_('store_test', self::testData($this->auditor))->assertOk();
        $approve('conflictos de interés');
        $this->post_('declare')->assertUnprocessable();
        $this->actingAs($this->auditor, 'office')->post_('declare', ['conflict' => ''])->assertOk();
        $approve('carta de compromiso');
        $this->post_('sign_commitment')->assertOk();
        $approve('carta de representación');
        $this->actingAs($this->auditee, 'office')->postJson(route('office.mipg.internal_audit.my_audits.sign_representation', $this->audit))->assertOk();
        $this->actingAs($this->head, 'office')->post_('approve_programme')->assertOk();

        $this->assertSame(AuditStatus::Execution, $this->audit->refresh()->status);
        $this->put_('plan', self::planning())->assertUnprocessable()->assertJsonPath('error', 'La auditoría ya no lo permite: está en ejecución.');
        // The programme changes with the approval of the head.
        $this->actingAs($this->auditor, 'office')->post_('store_test', self::testData($this->auditor))->assertUnprocessable();
        $this->actingAs($this->head, 'office')->post_('store_test', self::testData($this->auditor))->assertOk();
        $this->assertSame(2, AuditTest::count());
    }

    public function test_without_the_representation_letter_the_limitation_is_written(): void
    {
        $this->put_('plan', self::planning())->assertOk();
        $this->post_('store_test', self::testData($this->auditor))->assertOk();
        $this->post_('sign_commitment')->assertOk();
        $this->actingAs($this->auditor, 'office')->post_('declare')->assertOk();
        $this->put_('limit_scope', ['limitation' => 'El responsable no firmó'])->assertOk();

        $this->actingAs($this->head, 'office')->post_('approve_programme')->assertOk();
    }

    public function test_changing_what_the_letters_say_asks_to_sign_them_again(): void
    {
        $this->put_('plan', self::planning())->assertOk();
        $this->post_('sign_commitment')->assertOk();

        $this->put_('plan', self::planning(['understanding' => 'Recauda por cinco bancos']))->assertOk();
        $this->assertNotNull($this->audit->refresh()->commitment_signed_at);
        $this->put_('plan', self::planning(['scope' => 'También 2024']))->assertOk();
        $this->assertNull($this->audit->refresh()->commitment_signed_at);
    }

    public function test_who_is_audited_sees_only_theirs_and_only_once_it_was_announced(): void
    {
        $this->put_('plan', self::planning())->assertOk();
        $this->actingAs($this->auditee, 'office');
        $mine = route('office.mipg.internal_audit.my_audits.show', $this->audit);

        $this->get($mine)->assertNotFound();
        $this->get(route('office.mipg.internal_audit.audits.show', $this->audit))->assertForbidden();

        $this->actingAs($this->head, 'office')->post_('sign_commitment')->assertOk();
        $this->actingAs($this->auditee, 'office');
        $this->get($mine)->assertOk()->assertInertia(fn ($page) => $page->component('mipg/internal-audit/my-audits/Show')
            ->where('audit.pending', ['Firmar la carta de representación'])->missing('audit.tests')->missing('audit.risks')->missing('audit.understanding'));
        $this->get(route('office.mipg.internal_audit.my_audits.index'))->assertOk()->assertInertia(fn ($page) => $page->has('audits', 1));

        // The delegate sees it and does not sign; nobody else sees it.
        $this->actingAsRole(RoleName::Auditee, '300');
        $this->get($mine)->assertOk();
        $this->postJson(route('office.mipg.internal_audit.my_audits.sign_representation', $this->audit))->assertUnprocessable();
        $this->actingAsRole(RoleName::Auditee, '999');
        $this->get($mine)->assertNotFound();
        $this->actingAsRole(RoleName::Auditee);
        $this->get(route('office.mipg.internal_audit.my_audits.index'))->assertOk()->assertInertia(fn ($page) => $page->has('audits', 0)->where('notice', fn (string $notice): bool => $notice !== ''));
    }

    public function test_the_letters_are_printed(): void
    {
        $this->put_('plan', self::planning())->assertOk();

        foreach (['notice', 'commitment', 'representation'] as $letter) {
            $this->assertStringStartsWith('%PDF', $this->get($this->url('letter', ['letter' => $letter]))->assertOk()->getContent());
        }

        $this->get('/office/mipg/internal_audit/audits/'.$this->audit->number.'/letters/other')->assertNotFound();
    }

    public function test_they_are_searched(): void
    {
        $search = fn (array $filters): array => $this->get(route('office.mipg.internal_audit.audits.index', $filters))->assertOk()->inertiaProps('audits.rows');

        $this->assertCount(1, $search(['search' => 'tesor', 'year' => 2026, 'status' => 'planning']));
        $this->assertCount(0, $search(['search' => '%']));
        $this->assertCount(0, $search(['mine' => '1']));
        $this->actingAs($this->auditor, 'office');
        $this->assertCount(1, $search(['mine' => '1']));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function risk(array $changes = []): array
    {
        return ['description' => 'Recaudos sin registrar', 'probability' => 3, 'impact' => 5, 'control' => '', 'design' => [], ...$changes];
    }

    /**
     * @param  array<string, string>  $parameters
     */
    private function url(string $route, array $parameters = []): string
    {
        return route('office.mipg.internal_audit.audits.'.$route, ['audit' => $this->audit, ...$parameters]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function post_(string $route, array $data = []): TestResponse
    {
        return $this->postJson($this->url($route), $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function put_(string $route, array $data = []): TestResponse
    {
        return $this->putJson($this->url($route), $data);
    }
}
