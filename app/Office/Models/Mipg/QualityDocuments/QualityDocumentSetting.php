<?php

namespace App\Office\Models\Mipg\QualityDocuments;

use App\Models\Concerns\AuditsChanges;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * The only row of the settings, brought from Financiero.
 *
 * @property string $id
 * @property string $entity_code
 */
class QualityDocumentSetting extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];
}
