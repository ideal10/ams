<?php

namespace App\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Mail\ContactMessageMail;
use App\Site\Http\Requests\StoreContactRequest;
use App\Site\Models\ContactMessage;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Support\ContactSpamFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class ContactController extends Controller
{
    /**
     * The contact form: the message is stored for the Admin (Mensajes de
     * contacto) and mailed to those who may read it there. Spam gets the
     * same thanks, but is neither stored nor mailed.
     */
    public function store(StoreContactRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $thanks = back()->with('site.success', 'Gracias por escribirnos. Te contactaremos pronto.');

        if ($reason = ContactSpamFilter::reason($data)) {
            Log::info('Contact spam discarded', ['reason' => $reason, 'ip' => $request->ip()]);

            return $thanks;
        }

        $policy = PrivacyPolicyVersion::published()->where('number', $data['privacy_version'])->firstOrFail();

        $message = ContactMessage::create([
            'first_name' => $data['nombre'],
            'last_name' => $data['apellido'],
            'organization' => $data['entidad'],
            'phone' => $data['telefono'],
            'email' => $data['email'],
            'message' => $data['message'] ?? null,
            // The proof of consent (Ley 1581): which version, and when.
            'privacy_policy_version_id' => $policy->id,
            'privacy_accepted_at' => now(),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);

        // Queued: the message is already stored, so the visitor doesn't wait
        // for the mail server and nothing is lost if it fails.
        foreach (ContactMessage::recipients() as $user) {
            Mail::to($user)->locale($user->locale ?? config('app.locale'))
                ->queue(new ContactMessageMail($message, $user));
        }

        return $thanks;
    }
}
