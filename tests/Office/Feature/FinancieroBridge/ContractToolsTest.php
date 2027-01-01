<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Console\Commands\RefreshFinancieroContract;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\Bridge\ContractReference;
use App\Office\Services\Financiero\Bridge\Messages\PropertyAppraisalNotice;
use App\Office\Services\Treasury\Financiero\Handlers\PropertyAppraisalNoticeHandler;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TestCase;

/**
 * What a developer uses to change the contract. The commands write into the
 * project, so here they run on a copy of what they touch.
 */
class ContractToolsTest extends TestCase
{
    use ReadsBridgeExamples;

    private string $project;

    private string $copy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = base_path();
        Storage::fake('local');
        $this->copy = Storage::disk('local')->path('project');
        $contract = 'app/Office/Services/Financiero/Bridge/Contract.php';

        File::copyDirectory(self::examplesPath(), "{$this->copy}/".RefreshFinancieroContract::EXAMPLES);

        foreach ([$contract, ...ContractReference::GUIDES] as $file) {
            File::ensureDirectoryExists(dirname("{$this->copy}/{$file}"));
            File::copy("{$this->project}/{$file}", "{$this->copy}/{$file}");
        }
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->project);

        parent::tearDown();
    }

    #[DataProvider('guides')]
    public function test_the_reference_in_the_guides_is_the_one_of_the_classes(string $language, string $guide): void
    {
        $this->assertStringContainsString(
            ContractReference::render($language, $this->examples()),
            File::get(base_path($guide)),
            'Run `vendor/bin/sail artisan financiero:refresh-contract`.',
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function guides(): array
    {
        return array_map(fn (string $language): array => [$language, ContractReference::GUIDES[$language]], array_combine(array_keys(ContractReference::GUIDES), array_keys(ContractReference::GUIDES)));
    }

    public function test_refreshing_what_is_current_changes_nothing(): void
    {
        $before = $this->contents();

        $this->inTheCopy('financiero:refresh-contract');

        $this->assertSame($before, $this->contents());
    }

    public function test_an_edited_example_gets_its_hash_and_digest(): void
    {
        $path = "{$this->copy}/".RefreshFinancieroContract::EXAMPLES.'/payroll_sheet_audit.json';
        File::put($path, str_replace('"payroll_sheet_id": 41', '"payroll_sheet_id": 42', File::get($path)));

        $output = $this->inTheCopy('financiero:refresh-contract');

        $example = File::json($path);
        $manifest = File::json(dirname($path).'/manifest.json');
        $this->assertSame(Contract::hash($example['request']), $example['content_hash']);
        $this->assertSame(hash_file('sha256', $path), $manifest['files']['payroll_sheet_audit.json']);
        $this->assertNotSame(Contract::EXAMPLES_DIGEST, $manifest['digest']);
        $this->assertStringContainsString("EXAMPLES_DIGEST = '{$manifest['digest']}'", File::get("{$this->copy}/app/Office/Services/Financiero/Bridge/Contract.php"));
        $this->assertStringContainsString('in Financiero', $output);
    }

    public function test_a_new_message_works_as_it_is_made(): void
    {
        $output = $this->inTheCopy('make:bridge-message', ['name' => 'PropertyAppraisalNotice']);

        $files = [
            'app/Office/Services/Financiero/Bridge/Messages/PropertyAppraisalNotice.php',
            'app/Office/Services/Treasury/Financiero/Handlers/PropertyAppraisalNoticeHandler.php',
            'tests/Office/Feature/FinancieroBridge/PropertyAppraisalNoticeTest.php',
        ];

        foreach ($files as $file) {
            $this->assertStringContainsString($file, $output);
            require "{$this->copy}/{$file}";
        }

        $example = File::json("{$this->copy}/".RefreshFinancieroContract::EXAMPLES.'/property_appraisal_notice.json');
        $posting = (new FinancieroPosting)->forceFill(['type' => 'property_appraisal_notice', 'postable_id' => $example['request']['document_id']]);
        $message = app(PropertyAppraisalNoticeHandler::class)->message($posting);
        $this->assertSame($example['request'], $message->body());
        $this->assertSame([$example['path'], $example['content_hash']], ['/api'.PropertyAppraisalNotice::ENDPOINT, Contract::hash($message->body())]);
        $this->assertSame(self::shape(self::example('payroll_sheet_audit')['answers'][2]), self::shape($example['answers'][2]));

        $this->assertStringContainsString('already there', $this->inTheCopy('make:bridge-message', ['name' => 'PropertyAppraisalNotice'], exitCode: 1));
        $this->inTheCopy('make:bridge-message', ['name' => '../Evil'], exitCode: 2);
    }

    /**
     * @param  array<string, string>  $arguments
     */
    private function inTheCopy(string $command, array $arguments = [], int $exitCode = 0): string
    {
        $this->app->setBasePath($this->copy);

        try {
            $this->assertSame($exitCode, Artisan::call($command, $arguments));

            return Artisan::output();
        } finally {
            $this->app->setBasePath($this->project);
        }
    }

    /**
     * @return array<string, string>
     */
    private function contents(): array
    {
        return collect(File::allFiles($this->copy))->mapWithKeys(fn ($file): array => [$file->getRelativePathname() => $file->getContents()])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function examples(): array
    {
        return collect(glob(self::examplesPath('*.json')))
            ->reject(fn (string $path): bool => basename($path) === 'manifest.json')
            ->map(fn (string $path): array => self::example(basename($path, '.json')))
            ->values()->all();
    }
}
