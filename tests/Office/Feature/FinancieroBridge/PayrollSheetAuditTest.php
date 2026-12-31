<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\HumanResources\PayrollSheet;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\Messages\PayrollSheetAudit;
use App\Office\Services\Treasury\Financiero\FinancieroPostingDispatcher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Closure;
use Database\Factories\Office\Models\OfficeUserFactory;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TenantTestCase;

/**
 * The audit lines of payroll sheets, which Financiero keeps: recorded with the
 * upload or the void, sent in order, and never written twice.
 */
class PayrollSheetAuditTest extends TenantTestCase
{
    use ReadsBridgeExamples;

    /** @var list<array<string, mixed>> */
    private array $received = [];

    /** @var Closure(): PromiseInterface */
    private Closure $answer;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->financieroSpeaks();
        $this->user = OfficeUserFactory::new()->create(['username' => 'funcionario']);
        $this->answer = fn () => Http::response(['ok' => true, 'outcome' => 'recorded', 'code' => null]);
        Storage::fake('local');
        Queue::fake();
        Http::fake(function (Request $request) {
            $this->received[] = $request->data();

            return ($this->answer)();
        });
    }

    public function test_voiding_a_sheet_records_who_did_it_and_when(): void
    {
        $sheet = $this->sheet();
        $this->travelTo('2026-12-30 20:04:05');

        $this->actingAs($this->user, 'office')
            ->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->delete(route('office.payroll_sheets.destroy', $sheet))
            ->assertRedirect(route('office.payroll_sheets.index'));

        $this->assertSoftDeleted($sheet);
        $posting = FinancieroPosting::sole();
        $this->assertSame(["payroll_sheet:{$sheet->id}:audit:1", 'payroll_sheet_audit', $this->user->id], [$posting->idempotency_key, $posting->type, $posting->requested_by]);

        // Sent later, it still tells when it happened.
        $this->travel(3)->hours();
        $this->runJob($posting);

        $this->assertSame([
            'accion' => 'Void',
            'payroll_sheet_id' => $sheet->id,
            'username' => 'funcionario',
            'ip' => '192.0.2.10',
            'occurred_at' => '2026-12-30T15:04:05-05:00',
        ], $this->received[0]);
        $this->assertSame(self::shape(self::example('payroll_sheet_audit')['request']), self::shape($this->received[0]));
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_uploading_a_sheet_records_it_too(): void
    {
        $this->updateEntitySettings(['payroll_operator' => 'SOI']);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('COTIZANTES')->setCellValue('A2', 'Periodo: Enero - 2024 ')->fromArray(array_fill(0, 108, '1'), startCell: 'A10');
        $path = tempnam(sys_get_temp_dir(), 'payroll');
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        $this->actingAs($this->user, 'office')
            ->post(route('office.payroll_sheets.store'), ['fiscal_year' => '2024', 'month' => 1, 'file' => new UploadedFile($path, 'planilla.xlsx', test: true)])
            ->assertSessionHasNoErrors();

        $sheet = PayrollSheet::sole();
        $this->assertCount(1, $sheet->entries);
        $this->runJob(FinancieroPosting::where('idempotency_key', "payroll_sheet:{$sheet->id}:audit:0")->sole());
        $this->assertSame(['Create', $sheet->id, 'funcionario'], [$this->received[0]['accion'], $this->received[0]['payroll_sheet_id'], $this->received[0]['username']]);
    }

    public function test_a_sheet_whose_audit_cannot_be_recorded_is_not_voided(): void
    {
        $sheet = $this->sheet();
        Storage::put($sheet->path, 'x');
        $this->mock(FinancieroPostingRecorder::class, fn ($mock) => $mock->shouldReceive('audit')->andThrow(new RuntimeException('no row')));

        $this->actingAs($this->user, 'office')->delete(route('office.payroll_sheets.destroy', $sheet))->assertServerError();

        $this->assertNotSoftDeleted($sheet);
        Storage::assertExists($sheet->path);
    }

    public function test_a_sheet_that_cannot_be_read_leaves_neither_a_row_nor_an_audit(): void
    {
        $this->actingAs($this->user, 'office')
            ->post(route('office.payroll_sheets.store'), ['fiscal_year' => '2024', 'month' => 1, 'file' => UploadedFile::fake()->create('planilla.xlsx', 10)])
            ->assertSessionHasErrors(['parse']);

        $this->assertSame([0, 0], [PayrollSheet::withTrashed()->count(), FinancieroPosting::count()]);
        $this->assertSame([], Storage::allFiles('payroll-sheets'));
    }

    public function test_the_void_waits_for_the_upload(): void
    {
        $sheet = $this->sheet();
        $create = $this->audit($sheet, PayrollSheetAudit::CREATE);
        $void = $this->audit($sheet, PayrollSheetAudit::VOID);

        $this->runJob($void);
        $this->assertSame([], $this->received);

        Queue::fake();
        $this->runJob($create);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => $job->posting->is($void));
        $this->runJob($void);

        $this->assertSame(['Create', 'Void'], array_column($this->received, 'accion'));
    }

    public function test_recording_the_same_action_twice_keeps_the_first(): void
    {
        $sheet = $this->sheet();

        $this->assertTrue($this->audit($sheet, PayrollSheetAudit::VOID)->is($this->audit($sheet, PayrollSheetAudit::VOID)));

        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
    }

    public function test_one_an_old_financiero_may_already_have_waits_for_the_update(): void
    {
        $this->financieroSpeaks(contract: 0);
        $posting = $this->audit($this->sheet(), PayrollSheetAudit::CREATE);
        $this->answer = fn () => throw new ConnectionException('timed out');
        $this->runJob($posting);
        $this->assertTrue($posting->fresh()->may_be_booked);

        $this->travelTo($posting->fresh()->next_attempt_at);
        $this->answer = fn () => Http::response(['ok' => true, 'outcome' => 'recorded', 'code' => null, 'replayed' => true]);
        $this->runJob($posting);

        $this->assertSame([FinancieroPostingStatus::WAITING, 'booking_cycles'], [$posting->fresh()->status, $posting->fresh()->capability]);
        $this->assertCount(1, $this->received);

        $this->financieroSpeaks();
        app(FinancieroPostingDispatcher::class)->releaseWaiting();
        $this->runJob($posting);

        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
        $this->assertSame($this->received[0], $this->received[1]);
    }

    public function test_an_old_financiero_takes_a_first_try(): void
    {
        $this->financieroSpeaks(contract: 0);
        $this->answer = fn () => Http::response(['ok' => true]);
        $posting = $this->audit($this->sheet(), PayrollSheetAudit::CREATE);

        $this->runJob($posting);

        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    private function sheet(): PayrollSheet
    {
        return PayrollSheet::create([
            'filename' => 'planilla.xlsx',
            'path' => 'payroll-sheets/planilla.xlsx',
            'fiscal_year' => 2024,
            'month' => 1,
            'operator' => 'SOI',
            'office_user_id' => $this->user->id,
        ]);
    }

    private function audit(PayrollSheet $sheet, string $action): FinancieroPosting
    {
        return app(FinancieroPostingRecorder::class)->audit($sheet, $action, 'funcionario', '192.0.2.10');
    }

    private function runJob(FinancieroPosting $posting): void
    {
        app()->call([(new ProcessFinancieroPosting($posting))->withFakeQueueInteractions(), 'handle']);
    }
}
