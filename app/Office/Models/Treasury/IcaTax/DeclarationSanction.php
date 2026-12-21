<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\IcaTax\SanctionKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * One sanction of a declaration (line 31 is their sum): as the rule worked
 * it out, and as declared when staff overrode it.
 *
 * @property int $id
 * @property string $declaration_id
 * @property int|null $sanction_rule_id
 * @property SanctionKind $kind
 * @property string|null $financiero_code
 * @property Money $calculated_amount
 * @property Money $amount
 * @property bool $is_override
 * @property string|null $override_reason
 * @property array<string, mixed>|null $explanation
 */
class DeclarationSanction extends Model
{
    protected $table = 'ica_tax_declaration_sanctions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => SanctionKind::class,
            'calculated_amount' => MoneyCast::class,
            'amount' => MoneyCast::class,
            'is_override' => 'boolean',
            'explanation' => 'array',
        ];
    }

    public function declaration(): BelongsTo
    {
        return $this->belongsTo(Declaration::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(SanctionRule::class, 'sanction_rule_id');
    }
}
