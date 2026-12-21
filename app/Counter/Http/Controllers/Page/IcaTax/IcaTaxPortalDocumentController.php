<?php

namespace App\Counter\Http\Controllers\Page\IcaTax;

use App\Counter\Models\CounterUser;
use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Treasury\IcaTax\IcaDocuments;
use App\Office\Services\Treasury\IcaTax\IcaPortal;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The declaration and payment slip PDFs on the Counter, for a taxpayer the
 * user represents (404 otherwise). A draft has no PDF: it is not a
 * declaration until signed.
 */
class IcaTaxPortalDocumentController extends Controller
{
    public function __construct(
        private IcaPortal $portal,
        private IcaDocuments $documents,
    ) {}

    public function declaration(Request $request, Declaration $declaration): Response
    {
        abort_unless($this->portal->canSee($this->user($request), $declaration) && ! $declaration->status->isEditable(), 404);

        return $this->documents->declaration($declaration, $request);
    }

    public function slip(Request $request, PaymentSlip $slip): Response
    {
        $slip->loadMissing('declaration');
        abort_unless($slip->number !== null && $this->portal->canSee($this->user($request), $slip->declaration), 404);

        return $this->documents->slip($slip, $request);
    }

    private function user(Request $request): CounterUser
    {
        /** @var CounterUser */
        return $request->user('counter');
    }
}
