<?php

namespace App\Http\Controllers;

use App\Site\Models\ContactMessage;
use App\Site\Models\PrivacyPolicyVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Contacto → Mensajes de contacto: the messages sent from the Site's contact
 * form (App\Site\Http\Controllers\ContactController). List with search and a
 * read/unread filter, open one (which marks it read), mark it unread again,
 * delete.
 */
class ContactMessageController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:unread,read'],
        ]);

        $messages = ContactMessage::query()
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $query->where(fn (Builder $query) => $query
                ->where('first_name', 'like', "%{$q}%")
                ->orWhere('last_name', 'like', "%{$q}%")
                ->orWhere('organization', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")))
            ->when(($filters['status'] ?? null) === 'unread', fn (Builder $query) => $query->unread())
            ->when(($filters['status'] ?? null) === 'read', fn (Builder $query) => $query->whereNotNull('read_at'))
            ->latest()
            ->latest('id')
            ->paginate(40)
            ->withQueryString();

        return Inertia::render('contact-messages/Index', [
            'messages' => $messages->getCollection()->map(fn (ContactMessage $message): array => [
                'id' => $message->id,
                'name' => $message->fullName(),
                'organization' => $message->organization,
                'email' => $message->email,
                'excerpt' => Str::limit((string) $message->message, 120),
                'date' => PrivacyPolicyVersion::localDate($message->created_at),
                'read' => $message->isRead(),
            ]),
            'total' => trans_choice(':count mensaje|:count mensajes', $messages->total(), ['count' => number_format($messages->total(), 0, ',', '.')]),
            'unread' => ContactMessage::unread()->count(),
            // Laravel's own pagination markup; the page follows its links with Inertia.
            'pagination' => $messages->hasPages() ? (string) $messages->links('pagination::tailwind') : null,
            'filters' => (object) $filters,
            'hasFilters' => collect($filters)->filter()->isNotEmpty(),
        ]);
    }

    public function show(ContactMessage $contactMessage): Response
    {
        if (! $contactMessage->isRead()) {
            $contactMessage->update(['read_at' => now()]);
        }

        $whatsapp = (string) preg_replace('/\D+/', '', $contactMessage->phone);
        $policy = $contactMessage->privacyPolicyVersion;

        return Inertia::render('contact-messages/Show', [
            'message' => [
                'id' => $contactMessage->id,
                'name' => $contactMessage->fullName(),
                'organization' => $contactMessage->organization,
                'phone' => $contactMessage->phone,
                'email' => $contactMessage->email,
                'message' => $contactMessage->message,
                'date' => PrivacyPolicyVersion::localDate($contactMessage->created_at),
                'ip' => $contactMessage->ip_address,
                'userAgent' => $contactMessage->user_agent,
                'mailto' => 'mailto:'.$contactMessage->email.'?subject='.rawurlencode(__('Respuesta a tu mensaje a IDEAL.10')),
                'tel' => 'tel:'.preg_replace('/[^\d+]+/', '', $contactMessage->phone),
                'whatsapp' => static::whatsappUrl($whatsapp),
            ],
            // Proof of consent (Ley 1581): the version accepted, when, and
            // its exact text, even if the policy changed since.
            'consent' => $policy ? [
                ...$policy->lifetime(),
                'acceptedAt' => PrivacyPolicyVersion::localDate($contactMessage->privacy_accepted_at),
                'ip' => $contactMessage->ip_address,
                'html' => $policy->html(),
            ] : null,
        ]);
    }

    public function toggleRead(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->update(['read_at' => $contactMessage->isRead() ? null : now()]);

        return to_route('admin.contact-messages.index')
            ->with('admin.status', $contactMessage->isRead() ? __('Mensaje marcado como leído.') : __('Mensaje marcado como no leído.'));
    }

    /**
     * Logged without the sender's data (ContactMessage::deleteWithAuditTrail()):
     * it may be deleted at their request (Ley 1581).
     */
    public function destroy(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->deleteWithAuditTrail();

        return to_route('admin.contact-messages.index')->with('admin.status', __('Mensaje eliminado.'));
    }

    /**
     * A wa.me link for a number of at least 10 digits. Colombian mobiles are
     * 10 digits starting with 3: they get the country code.
     */
    private static function whatsappUrl(string $digits): ?string
    {
        if (strlen($digits) < 10) {
            return null;
        }

        return 'https://wa.me/'.(strlen($digits) === 10 && str_starts_with($digits, '3') ? '57'.$digits : $digits);
    }
}
