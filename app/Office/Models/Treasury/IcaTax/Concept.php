<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\ConceptBase;
use App\Office\Enums\Treasury\IcaTax\ConceptRounding;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A concept the entity charges on the ICA form (lines 20 to 24): what it is
 * worked out from, how it is rounded, whether the prompt-payment discount
 * and late interest apply to it, and the Financiero concept codes it posts
 * to. A concept is active only once Financiero confirmed it has accounts.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property FormLine $form_line
 * @property ConceptBase $base
 * @property ConceptRounding $rounding
 * @property bool $applies_discount
 * @property bool $applies_interest
 * @property string|null $financiero_code
 * @property string|null $discount_financiero_code
 * @property string|null $interest_financiero_code
 * @property CarbonInterface|null $financiero_account_confirmed_at
 * @property int $sort_order
 * @property bool $is_active
 */
class Concept extends Model
{
    use AuditsChanges, HasFactory;

    protected $table = 'ica_tax_concepts';

    protected $fillable = [
        'code', 'name', 'form_line', 'base', 'rounding', 'applies_discount', 'applies_interest',
        'financiero_code', 'discount_financiero_code', 'interest_financiero_code', 'sort_order', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'form_line' => FormLine::class,
            'base' => ConceptBase::class,
            'rounding' => ConceptRounding::class,
            'applies_discount' => 'boolean',
            'applies_interest' => 'boolean',
            'financiero_account_confirmed_at' => 'datetime',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ConceptRate::class);
    }
}
