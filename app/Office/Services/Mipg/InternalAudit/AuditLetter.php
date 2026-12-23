<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\MipgPdf;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * The letters of an audit, printed to sign by hand when they were not
 * accepted in the system.
 */
enum AuditLetter: string
{
    case Notice = 'notice';
    case Commitment = 'commitment';
    case Representation = 'representation';

    public function title(): string
    {
        return match ($this) {
            self::Notice => 'Anuncio de auditoría',
            self::Commitment => 'Carta de compromiso',
            self::Representation => 'Carta de representación',
        };
    }

    public function pdf(InternalAudit $audit): PdfBuilder
    {
        $audit->loadMissing(['members.user', 'commitmentSigner', 'representationSigner']);

        return MipgPdf::make('internal-audit.letter', ['letter' => $this, 'audit' => InternalAuditCatalog::summary($audit), 'today' => ArchiveClock::today()], "{$this->value}_{$audit->number}.pdf");
    }
}
