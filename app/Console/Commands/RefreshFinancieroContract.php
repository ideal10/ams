<?php

namespace App\Console\Commands;

use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\Bridge\ContractReference;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * For whoever changes the contract with Financiero: after editing an example
 * file or a message class, works out again what follows from them (the content
 * hashes, the manifest, its digest and the reference in the guides). Financiero
 * holds its own copy of the example files and of the digest.
 */
class RefreshFinancieroContract extends Command
{
    public const string EXAMPLES = 'tests/Fixtures/FinancieroBridge/v1';

    private const int JSON = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    protected $signature = 'financiero:refresh-contract';

    protected $description = 'Work out again the hashes, the digest and the reference of the contract with Financiero';

    public function handle(): int
    {
        $examples = $digests = [];
        $listing = '';

        foreach (File::glob(base_path(self::EXAMPLES.'/*.json')) as $path) {
            $file = basename($path);

            if ($file === 'manifest.json') {
                continue;
            }

            $example = File::json($path, JSON_THROW_ON_ERROR);

            if (isset($example['content_hash'])) {
                // In place: an empty object of the file would come out of an array as a list.
                File::put($path, str_replace($example['content_hash'], Contract::hash($example['request']), File::get($path)));
            }

            $examples[] = $example;
            $digests[$file] = hash_file('sha256', $path);
            $listing .= "{$digests[$file]}  {$file}\n";
        }

        $digest = hash('sha256', $listing);
        File::put(base_path(self::EXAMPLES.'/manifest.json'), json_encode(['contract' => Contract::VERSION, 'files' => $digests, 'digest' => $digest], self::JSON)."\n");
        $this->replaceDigest($digest);

        foreach (ContractReference::GUIDES as $language => $guide) {
            File::put(base_path($guide), ContractReference::replaceIn(File::get(base_path($guide)), ContractReference::render($language, $examples)));
        }

        $this->info("Digest: {$digest}");

        if ($digest !== Contract::EXAMPLES_DIGEST) {
            $this->warn('Copy the example files to tests/Fixtures/AmsBridge/v1 in Financiero, and the digest to its App\Http\AmsContract.');
        }

        return self::SUCCESS;
    }

    private function replaceDigest(string $digest): void
    {
        $path = app_path('Office/Services/Financiero/Bridge/Contract.php');

        File::put($path, preg_replace("/(EXAMPLES_DIGEST = ')[0-9a-f]{64}'/", '${1}'.$digest."'", File::get($path)));
    }
}
