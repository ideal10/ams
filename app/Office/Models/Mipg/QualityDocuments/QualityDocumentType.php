<?php

namespace App\Office\Models\Mipg\QualityDocuments;

use App\Models\Concerns\AuditsChanges;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Procedure, format, manual…
 *
 * @property string $id
 * @property int $number
 * @property string $name
 * @property string $prefix
 * @property bool $is_active
 */
class QualityDocumentType extends Model
{
    use AuditsChanges, HasUlids;

    /** The type whose documents say which policy they are. */
    public const string POLICY_PREFIX = 'PO';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'is_active' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function isPolicy(): bool
    {
        return $this->prefix === self::POLICY_PREFIX;
    }
}
