<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * One line of a declaration's form: what the engine calculated, what was
 * declared (the same unless staff overrode it, with a reason), and how it
 * was calculated (`explanation`: the inputs and the rule used).
 *
 * @property int $id
 * @property string $declaration_id
 * @property FormLine $line
 * @property int|null $concept_id
 * @property Money $calculated_amount
 * @property Money $amount
 * @property bool $is_override
 * @property string|null $override_reason
 * @property array<string, mixed>|null $explanation
 * @property Concept|null $concept
 */
class DeclarationLine extends Model
{
    protected $table = 'ica_tax_declaration_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'line' => FormLine::class,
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

    public function concept(): BelongsTo
    {
        return $this->belongsTo(Concept::class);
    }
}
