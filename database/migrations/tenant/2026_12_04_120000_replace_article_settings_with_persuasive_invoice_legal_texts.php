<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces the two statute articles the persuasive invoice spliced into its
 * paragraphs with one legal text per paragraph: the legal basis (after "Ley
 * 1819 de 2016,"), the appeal basis (after "en virtud de") and the
 * notification basis (after "artículo No.354 Ley 1819 de 2016,").
 *
 * The first two are filled with the wording the invoice printed from the old
 * articles. The notification text had no setting before, so it starts empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->text('legal_basis_text')->nullable()->after('clearance_signer_title');
            $table->text('appeal_text')->nullable()->after('legal_basis_text');
            $table->text('notification_text')->nullable()->after('appeal_text');
        });

        DB::table('property_tax_document_settings')->orderBy('id')->each(function (object $settings) {
            DB::table('property_tax_document_settings')->where('id', $settings->id)->update([
                'legal_basis_text' => filled($settings->property_tax_article) ? $settings->property_tax_article : null,
                'appeal_text' => self::appealText($settings->notification_article, $settings->property_tax_article),
            ]);
        });

        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->dropColumn(['property_tax_article', 'notification_article']);
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->string('property_tax_article')->nullable()->after('clearance_signer_title');
            $table->string('notification_article')->nullable()->after('property_tax_article');
        });

        // The notification article was folded into the appeal text and
        // cannot be recovered from it.
        DB::table('property_tax_document_settings')->update([
            'property_tax_article' => DB::raw('LEFT(legal_basis_text, 255)'),
        ]);

        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->dropColumn(['legal_basis_text', 'appeal_text', 'notification_text']);
        });
    }

    /**
     * The appeal sentence as the invoice built it from the two articles:
     * "en virtud de los {notification} y siguientes del {property tax}".
     */
    public static function appealText(?string $notificationArticle, ?string $propertyTaxArticle): ?string
    {
        if (blank($notificationArticle)) {
            return null;
        }

        return 'los '.$notificationArticle.' y siguientes'
            .(filled($propertyTaxArticle) ? ' del '.$propertyTaxArticle : '');
    }
};
