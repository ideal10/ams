<?php

namespace App\Office\Models\Mipg\InternalAudit\Concerns;

use App\Office\Models\Mipg\InternalAudit\AuditDocument;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * What takes files, stored by `InternalAuditFiles`.
 *
 * @property-read Collection<int, AuditDocument> $documents
 */
trait HasDocuments
{
    public function documents(): MorphMany
    {
        return $this->morphMany(AuditDocument::class, 'subject')->orderBy('id');
    }
}
