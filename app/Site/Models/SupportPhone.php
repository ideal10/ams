<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Concerns\HasManualOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

class SupportPhone extends Model
{
    use AuditsChanges, HasFactory, HasManualOrder;

    protected $fillable = [
        'number',
        'type',
        'order',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'order' => 'integer',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order');
    }

    /** The first active WhatsApp number: the one the site's chat buttons open. */
    public static function primaryWhatsapp(): ?self
    {
        return static::active()->ordered()->where('type', 'whatsapp')->first();
    }

    /**
     * Link for the Site: WhatsApp numbers go through the click counter
     * (WhatsappController, which then opens the chat); others dial directly.
     * While the Site is dark there is no counter, so the chat opens directly.
     */
    public function publicHref(): string
    {
        return $this->isWhatsapp() && Route::has('site.whatsapp.open') ? route('site.whatsapp.open', $this) : $this->href();
    }

    /** wa.me link with a message already typed in the chat box. */
    public function whatsappHref(string $text = 'Hola, quiero más información sobre IDEAL.10.'): string
    {
        return $this->href().'?text='.rawurlencode($text);
    }

    public function isWhatsapp(): bool
    {
        return $this->type === 'whatsapp';
    }

    /**
     * The 10 digits of a Colombian number however it was typed: spaces,
     * dashes, dots, parentheses and a leading +57 / 57 are dropped
     * ("+57 312-586-3064" → "3125863064"). Anything else is left as digits
     * for validation to reject.
     */
    public static function normalizeNumber(string $number): string
    {
        $digits = preg_replace('/\D/', '', $number);

        return strlen($digits) === 12 && str_starts_with($digits, '57') ? substr($digits, 2) : $digits;
    }

    /** Colombian mobiles start with 3 (only these can use WhatsApp); landlines with 60. */
    public static function isMobileNumber(string $digits): bool
    {
        return (bool) preg_match('/^3\d{9}$/', $digits);
    }

    /** "3125863064" → "312 586 3064" (left as is if it isn't 10 digits). */
    public function formattedNumber(): string
    {
        $digits = static::normalizeNumber($this->number);

        return strlen($digits) === 10
            ? substr($digits, 0, 3).' '.substr($digits, 3, 3).' '.substr($digits, 6)
            : $this->number;
    }

    public function href(): string
    {
        $digits = static::normalizeNumber($this->number);

        // wa.me wants the full number without "+" (https://faq.whatsapp.com/5913398998672934).
        return $this->isWhatsapp()
            ? "https://wa.me/57{$digits}"
            : "tel:+57{$digits}";
    }

    public function label(): string
    {
        return $this->isWhatsapp() ? 'WhatsApp' : 'Teléfono';
    }

    /**
     * What the Site pages (Vue) need to show and link the number.
     *
     * @return array{id: int, href: string, number: string, label: string, isWhatsapp: bool}
     */
    public function publicData(): array
    {
        return [
            'id' => $this->id,
            'href' => $this->publicHref(),
            'number' => $this->formattedNumber(),
            'label' => $this->label(),
            'isWhatsapp' => $this->isWhatsapp(),
        ];
    }
}
