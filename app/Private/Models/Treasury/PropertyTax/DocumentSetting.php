<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Property Tax Document Settings
 *
 * The tenant's property tax document settings, kept as a single row: the
 * treasurer (name and title) who signs persuasive invoices and legal notifications, the
 * clearance certificate signer, the legal texts persuasive invoices cite,
 * how the tenant issues persuasive invoices (mass, manual or both), and the
 * bank barcode prefix (`codini`) and entity code (`codigo`) printed
 * on invoices. Every column is optional: documents leave out what is not set,
 * and invoices carry no barcode until both barcode values are.
 *
 * @property int $id
 * @property string|null $treasurer_name
 * @property string|null $treasurer_title
 * @property string $treasurer_title_article
 * @property bool $issuer_uses_treasurer_title
 * @property string|null $clearance_signer_name
 * @property string|null $clearance_signer_title
 * @property string|null $legal_basis_text
 * @property string|null $appeal_text
 * @property string|null $notification_text
 * @property PersuasiveInvoiceGenerationMode $persuasive_invoice_generation_mode
 * @property string|null $barcode_prefix
 * @property string|null $barcode_code
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class DocumentSetting extends Model
{
    use AuditsChanges, HasFactory;

    protected $table = 'property_tax_document_settings';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issuer_uses_treasurer_title' => 'boolean',
            'persuasive_invoice_generation_mode' => PersuasiveInvoiceGenerationMode::class,
        ];
    }

    /**
     * Label of the treasurer title, printed (uppercase, highlighted) where the
     * persuasive invoice needs it but it is not configured.
     */
    public const TREASURER_TITLE_LABEL = 'Cargo del tesorero';

    /**
     * Articles the treasurer title can take when it opens the persuasive
     * invoice ("La Tesorera Municipal…", "El Tesorero Municipal…").
     *
     * @var list<string>
     */
    public const TREASURER_TITLE_ARTICLES = ['La', 'El'];

    /**
     * Labels of the persuasive invoice legal texts, shared by the settings
     * form and the PDF, which prints a text's label in uppercase over a
     * yellow background while it is not configured.
     *
     * @var array<string, string>
     */
    public const PERSUASIVE_INVOICE_TEXT_LABELS = [
        'legal_basis_text' => 'Fundamento legal',
        'appeal_text' => 'Fundamento del recurso',
        'notification_text' => 'Fundamento de la notificación',
    ];

    /**
     * The fixed wording around each persuasive invoice legal text, as
     * [before, after], for the settings form's preview. Each pair is the
     * exact text that surrounds the setting in
     * pdf/treasury/property-tax/partials/persuasive-invoice-content.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const PERSUASIVE_INVOICE_TEXT_CONTEXT = [
        'legal_basis_text' => ['modificada por el artículo 354 de la Ley 1819 de 2016, ', ' profiere el presente acto de liquidación'],
        'appeal_text' => ['siguientes a la notificación del presente acto, en virtud de ', '. Una vez en firme el presente acto'],
        'notification_text' => ['conforme al artículo No.354 Ley 1819 de 2016, ', '.'],
    ];

    /**
     * The tenant's settings row, or an unsaved empty one when the tenant has
     * none yet.
     */
    public static function current(): self
    {
        return static::query()->oldest('id')->first() ?? new static;
    }

    /**
     * The appeal text as persuasive invoices used to build it from the
     * notification and property tax statute articles: "los {notification} y
     * siguientes del {property tax}". Null without a notification article.
     */
    public static function appealTextFromArticles(?string $notificationArticle, ?string $propertyTaxArticle): ?string
    {
        if (blank($notificationArticle)) {
            return null;
        }

        return 'los '.trim($notificationArticle).' y siguientes'
            .(filled($propertyTaxArticle) ? ' del '.trim($propertyTaxArticle) : '');
    }

    /**
     * The article printed before the treasurer title; "El" unless the tenant
     * chose another.
     */
    public function treasurerTitleArticle(): string
    {
        return $this->treasurer_title_article ?? 'El';
    }

    /**
     * How the tenant issues persuasive invoices; mass generation until the
     * tenant chooses otherwise.
     */
    public function persuasiveInvoiceGenerationMode(): PersuasiveInvoiceGenerationMode
    {
        return $this->persuasive_invoice_generation_mode ?? PersuasiveInvoiceGenerationMode::MASS;
    }

    /**
     * Whether invoices can carry a barcode.
     */
    public function hasBarcode(): bool
    {
        return filled($this->barcode_prefix) && filled($this->barcode_code);
    }
}
