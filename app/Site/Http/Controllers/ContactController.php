<?php

namespace App\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Site\Http\Requests\StoreContactRequest;
use Illuminate\Http\RedirectResponse;

class ContactController extends Controller
{
    /**
     * The contact form. Like ideal-10.com before the merge, it only
     * validates: the message is not sent or stored anywhere yet.
     *
     * TODO: deliver the message (mail, or save it for the Admin).
     */
    public function store(StoreContactRequest $request): RedirectResponse
    {
        return back()->with('site.success', 'Gracias por escribirnos. Te contactaremos pronto.');
    }
}
