<?php

namespace App\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Site\Models\SupportPhone;
use App\Site\Support\VisitTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Site's WhatsApp buttons point here so clicks can be counted (with the
 * page they came from), then the visitor is sent on to the chat.
 */
class WhatsappController extends Controller
{
    public function open(Request $request, SupportPhone $supportPhone): RedirectResponse
    {
        abort_unless($supportPhone->active && $supportPhone->isWhatsapp(), 404);

        VisitTracker::record($request, 'whatsapp', VisitTracker::internalReferrerPath($request));

        return redirect()->away($supportPhone->whatsappHref());
    }
}
