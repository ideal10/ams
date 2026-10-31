<?php

namespace Tests\Private\Feature\Audit;

use App\Models\Concerns\AuditsChanges;
use App\Models\FinancieroServicePrincipal;
use App\Models\FinancieroServiceToken;
use App\Private\Models\Authorization\Permission;
use App\Private\Models\HumanResources\PayrollSheetEntry;
use App\Private\Models\Treasury\ICATax\DeclarationActivityDetail;
use App\Private\Models\Treasury\ICATax\DeclarationSanction;
use App\Private\Models\Treasury\ICATax\DeclarationTaxableBase;
use App\Private\Models\Treasury\PropertyDataImportResultDetail;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationEffect;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationIssue;
use App\Private\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Public\Models\PublicUser;
use Illuminate\Database\Eloquent\Model;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Every Eloquent model is either audited or listed here with the reason it
 * is not, so adding a model forces an explicit audit decision.
 */
class AuditCoverageTest extends TestCase
{
    public const FORBIDDEN = ['password', 'remember_token', 'token', 'barcode_bytes', 'file', 'service_data', 'settings'];

    /**
     * @var array<class-string, string>
     */
    private const EXCLUDED = [
        Permission::class => 'Catalog is defined in code (Permission enum); assignments are logged through Spatie events.',
        Assessment::class => 'Recomputed by the calculation service from audited inputs.',
        AssessmentDetail::class => 'Bulk-inserted rows derived from an assessment.',
        AgreementInstallment::class => 'Derived from the audited agreement.',
        PropertyDataImportResultDetail::class => 'One row per imported CSV line; the import result is audited.',
        PropertyMutationIssue::class => 'Derived diagnostics, recomputed by every validation of the audited mutation.',
        PropertyMutationEffect::class => 'Insert-only ledger of an apply; each subject change it records is audited on the subject itself.',
        DeclarationActivityDetail::class => 'Derived from the audited ICA declaration.',
        DeclarationSanction::class => 'Derived from the audited ICA declaration.',
        DeclarationTaxableBase::class => 'Derived from the audited ICA declaration.',
        PayrollSheetEntry::class => 'One row per payroll line; the payroll sheet is audited.',
        PublicUser::class => 'Citizen self-registration; high volume and not staff-managed.',
        FinancieroServiceToken::class => 'Secret token; never logged.',
        FinancieroServicePrincipal::class => 'Service identity minted by an artisan command and written with tenancy initialized, so its activity would land in a tenant database.',
    ];

    /**
     * @return list<class-string<Model>>
     */
    public static function modelClasses(): array
    {
        $classes = [];

        foreach (Finder::create()->files()->in(base_path('app'))->name('*.php')->path('/Models\//') as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

            if (class_exists($class) && is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * @return list<class-string<Model>>
     */
    public static function auditedModelClasses(): array
    {
        return array_values(array_filter(
            self::modelClasses(),
            fn (string $class): bool => in_array(AuditsChanges::class, class_uses_recursive($class), true),
        ));
    }

    public function test_every_model_is_audited_or_explicitly_excluded(): void
    {
        $undecided = array_values(array_filter(
            self::modelClasses(),
            fn (string $class): bool => ! in_array($class, self::auditedModelClasses(), true)
                && ! array_key_exists($class, self::EXCLUDED),
        ));

        $this->assertSame([], $undecided, 'Add AuditsChanges to these models or list them in EXCLUDED with a reason.');
    }

    public function test_excluded_models_are_not_audited_and_still_exist(): void
    {
        foreach (self::EXCLUDED as $class => $reason) {
            $this->assertTrue(class_exists($class), $class);
            $this->assertNotContains($class, self::auditedModelClasses(), $class);
            $this->assertNotSame('', $reason);
        }
    }
}
