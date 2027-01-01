<?php

namespace Tests\Bridge;

use App\Office\Exceptions\Mipg\Processes\ProcessWriteBlocked;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Services\Mipg\Processes\ProcessWriter;
use PHPUnit\Framework\Attributes\Group;
use Tests\Bridge\Support\FinancieroApp;

/**
 * The processes, which AMS owns and Financiero keeps a copy of.
 */
#[Group('bridge')]
class ProcessesTest extends BridgeTestCase
{
    private const array NEW_PROCESS = ['name' => 'CONTROL INTERNO', 'classification' => '1', 'prefix' => 'CIN', 'is_active' => true, 'dependency_code' => null, 'owner_identification' => ''];

    protected function financiero(): FinancieroApp
    {
        return new FinancieroApp('createProcesses');
    }

    public function test_ams_takes_the_processes_over_and_saves_them_in_both(): void
    {
        $this->assertSame([['process' => '9', 'documents' => 2]], app(ProcessWriter::class)->bring('100')['orphan_documents']);
        $this->assertBothHaveTheSame(['PLA', 'ENT', 'ARC']);

        $process = app(ProcessWriter::class)->save(null, self::NEW_PROCESS, '100');
        app(ProcessWriter::class)->save($process, [...self::NEW_PROCESS, 'name' => 'EVALUACIÓN'], '100');

        $this->assertBothHaveTheSame(['PLA', 'ENT', 'ARC', 'CIN']);
        $this->assertBlocked('refused', fn () => app(ProcessWriter::class)->save(null, [...self::NEW_PROCESS, 'prefix' => 'ARC'], '100'));
        $this->assertSame(4, QualityProcess::count());
    }

    public function test_a_lost_answer_is_mended_by_bringing_them_again(): void
    {
        app(ProcessWriter::class)->bring('100');
        $this->toFinanciero->loseNextAnswerFrom('quality-processes-save');

        $this->assertBlocked('unavailable', fn () => app(ProcessWriter::class)->save(null, self::NEW_PROCESS, '100'));
        $this->assertSame(3, QualityProcess::count());

        app(ProcessWriter::class)->bring('100');

        $this->assertBothHaveTheSame(['PLA', 'ENT', 'ARC', 'CIN']);
        $this->assertTrue($this->toFinanciero->isIntact());
    }

    /**
     * @param  list<string>  $prefixes  in the order of their numbers
     */
    private function assertBothHaveTheSame(array $prefixes): void
    {
        $there = array_map(
            fn (array $row): array => [(int) $row['id'], $row['nombre'], $row['prefijo'], $row['ams_id']],
            $this->financiero->rows('SELECT id, nombre, prefijo, ams_id FROM calprocesos ORDER BY id'),
        );
        $here = QualityProcess::query()->orderBy('number')->get()->map(fn (QualityProcess $process): array => [$process->number, $process->name, $process->prefix, $process->id])->all();

        $this->assertSame($there, $here);
        $this->assertSame($prefixes, array_column($here, 2));
    }

    private function assertBlocked(string $reason, callable $write): void
    {
        try {
            $write();
            $this->fail('The process was written.');
        } catch (ProcessWriteBlocked $e) {
            $this->assertSame("exceptions.office.processes.{$reason}", $e->translationKey());
        }
    }
}
