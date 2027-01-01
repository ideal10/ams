<?php

namespace Tests\Office\Unit;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use SplFileInfo;
use Tests\TestCase;

/**
 * Everything AMS says to Financiero or reads from it goes through
 * `app/Office/Services/Financiero`, where it is a message of the contract. A
 * call made anywhere else has no row in the log, no retry and no example that
 * both repositories check.
 */
class BridgeBoundaryTest extends TestCase
{
    private const string BRIDGE = 'app/Office/Services/Financiero/';

    /**
     * @param  list<string>  $allowed  the files outside the bridge that may, and do
     */
    #[DataProvider('waysOut')]
    public function test_only_the_bridge_talks_to_financiero(string $pattern, array $allowed): void
    {
        $found = collect(File::allFiles(app_path()))
            ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'php' && preg_match($pattern, File::get($file->getPathname())) === 1)
            ->map(fn (SplFileInfo $file): string => 'app/'.$file->getRelativePathname())
            ->reject(fn (string $path): bool => str_starts_with($path, self::BRIDGE))
            ->sort()->values()->all();

        // One that no longer does leaves the list too.
        $this->assertSame($allowed, $found, 'Add the call to '.self::BRIDGE.' (see "Adding a message" in docs/financiero-bridge.md).');
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function waysOut(): array
    {
        return [
            'HTTP calls' => ['/\bHttp::|\bGuzzleHttp\b|\bcurl_init\b/', [
                // The payment gateways.
                'app/Office/Services/Treasury/EcollectElectronicPaymentService.php',
                'app/Office/Services/Treasury/WompiElectronicPaymentService.php',
                // Who signs in, asked centrally with the sign-in client's secret: an entity without a tenant has no bridge.
                'app/Services/Identity/FinancieroUserApi.php',
                // The Site's own render process.
                'app/Site/Support/SiteSsrGateway.php',
            ]],
            'the database of Financiero' => ['/\blegacyDatabase\(/', [
                // Imports, run once.
                'app/Console/Commands/ImportPropertyTaxDocumentSettings.php',
                'app/Console/Commands/MigrateDFU.php',
                'app/Models/Tenant.php',
                // TRANSITIONAL: the open years of a Financiero that cannot say them.
                'app/Office/Http/Controllers/HumanResources/PayrollSheetController.php',
            ]],
            // Under whatever name the client was given.
            'calls that are not messages' => ['/FinancieroApiClient\s+\$(\w+)(?=.*(\$|->)\1->(get|post)\()|(\bclient|FinancieroApiClient::class\))->(get|post)\(/s', []],
        ];
    }
}
