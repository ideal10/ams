<?php

namespace Tests\Office\Feature\Audit;

use App\Counter\Models\CounterUser;
use App\Models\AdminCommandRun;
use App\Models\Concerns\AuditsChanges;
use App\Models\FinancieroServicePrincipal;
use App\Models\FinancieroServiceToken;
use App\Models\IdentityAccessRequest;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\IdentityMembership;
use App\Models\OAuthAccessToken;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Office\Models\Authorization\Permission;
use App\Office\Models\HumanResources\PayrollSheetEntry;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Models\Mipg\DocumentManagement\ArchiveEliminationItem;
use App\Office\Models\Mipg\DocumentManagement\ArchiveEliminationObservation;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFileGrant;
use App\Office\Models\Mipg\DocumentManagement\ArchiveTransferItem;
use App\Office\Models\Mipg\DocumentManagement\RetentionDocumentType;
use App\Office\Models\Mipg\DocumentManagement\RetentionSeries;
use App\Office\Models\Mipg\InternalAudit\AuditPlanRating;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPostingAttempt;
use App\Office\Models\Treasury\IcaTax\AccessCode;
use App\Office\Models\Treasury\IcaTax\DeclarationActivity;
use App\Office\Models\Treasury\IcaTax\DeclarationLine;
use App\Office\Models\Treasury\IcaTax\DeclarationSanction;
use App\Office\Models\Treasury\IcaTax\DeclarationSignature;
use App\Office\Models\Treasury\IcaTax\WithholdingDetail;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Ledger\TransactionLine;
use App\Office\Models\Treasury\PropertyDataImportResultDetail;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutationEffect;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutationIssue;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Site\Models\ContactMessage;
use App\Site\Models\SiteVisit;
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
        PayrollSheetEntry::class => 'One row per payroll line; the payroll sheet is audited.',
        ArchiveDocument::class => 'Document of a file, in the audit entry of the file.',
        ArchiveEliminationItem::class => 'File of an elimination, in the audit entry of the elimination.',
        ArchiveEliminationObservation::class => 'Observation to an elimination, in the audit entry of the elimination.',
        ArchiveFileGrant::class => 'Access to a file, in the audit entry of the file.',
        ArchiveTransferItem::class => 'File of a transfer, in the audit entry of the transfer.',
        RetentionSeries::class => 'Row of a retention schedule; its changes are part of the audit entry of the schedule.',
        RetentionDocumentType::class => 'Document type of a series, in the audit entry of the retention schedule.',
        AuditPlanRating::class => 'Rating of a unit, in the audit entry of the annual plan.',
        CounterUser::class => 'Citizen self-registration; high volume and not staff-managed.',
        FinancieroServiceToken::class => 'Secret token; never logged.',
        AdminCommandRun::class => 'The command runner log is itself the audit trail of what Admin users ran.',
        FinancieroBridgeState::class => 'What the last health check and the last messages said of Financiero; written by the queue.',
        FinancieroPosting::class => 'Posting log written by the queue on every attempt; it is itself the audit trail of what reached Financiero.',
        FinancieroPostingAttempt::class => 'Insert-only log of each try at sending a posting.',
        TaxpayerAccount::class => 'Opened automatically by the ledger the first time a taxpayer has a movement; its balance lives in its transactions.',
        LedgerEvent::class => 'Outbox of what the ledger still has to record; the payment or document it names is audited.',
        Transaction::class => 'Append-only ledger written only by TreasuryLedger; a correction is a new reversal transaction, never an update.',
        TransactionLine::class => 'Insert-only lines of an append-only ledger transaction.',
        FinancieroServicePrincipal::class => 'Service identity minted by an artisan command and written with tenancy initialized, so its activity would land in a tenant database.',
        SiteVisit::class => 'High volume and not staff-managed; only the visit itself is logged, not the model.',
        ContactMessage::class => 'Written by Site visitors and full of personal data; only its deletion is logged, without that data (ContactMessage::deleteWithAuditTrail()).',
        IdentityAccessRequest::class => 'What each person asked and who decided it is in the row itself; every decision is logged on the entity (IdentityAudit).',
        IdentityAccount::class => 'Central sign-in account, written by the identity:* console commands and the issuer (last sign-in, password set by mail); its ID number and its access are logged by IdentityAudit.',
        IdentityFinancieroUser::class => 'Copy of each Financiero\'s users, refreshed every hour; who is linked to one and by whom is logged on the entity (IdentityAudit).',
        IdentityMembership::class => 'Copy of tenant Office links and role names, rewritten by identity:link-office-users on every run; the Office users and roles it copies are audited.',
        OAuthClient::class => 'Registered from the console (identity:client) and holds a hashed secret; revisit when Admin screens manage clients.',
        OAuthAuthorizationCode::class => 'Single-use code that lives a minute, written on every sign-in.',
        OAuthAccessToken::class => 'Short-lived hashed token written on every sign-in.',
        DeclarationLine::class => 'Form lines worked out by IcaFilingService while the audited ICA declaration is a draft; a filed declaration never changes.',
        DeclarationActivity::class => 'Activities copied onto an audited ICA declaration by IcaFilingService while it is a draft.',
        DeclarationSanction::class => 'Sanctions worked out by IcaFilingService while the audited ICA declaration is a draft.',
        WithholdingDetail::class => 'Rows of a withholding return written by IcaFilingService while the audited ICA declaration is a draft.',
        AccessCode::class => 'One-time hashed codes; issuing and redeeming them is recorded on the audited representation and by who issued them (created_by, used_by).',
        DeclarationSignature::class => 'Write-once signature evidence (signer, IP, content hash); it is itself the audit record of a Counter filing.',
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
