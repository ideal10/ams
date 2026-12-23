<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\ReportFrequency;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A report the law asks of internal control.
 *
 * @property string $id
 * @property int $number
 * @property string $name
 * @property string $legal_basis
 * @property string $addressee
 * @property ReportFrequency $frequency
 * @property list<string> $due_days one for each period of the frequency, see `LegalReportCalendar::day()`
 * @property bool $is_published
 * @property string $notes
 * @property bool $is_active
 */
class LegalReportKind extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'frequency' => ReportFrequency::class, 'due_days' => 'array', 'is_published' => 'boolean', 'is_active' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }
}
