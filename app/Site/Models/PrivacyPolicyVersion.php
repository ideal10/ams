<?php

namespace App\Site\Models;

use App\Models\AdminUser;
use App\Models\Concerns\AuditsChanges;
use App\Site\Support\Markdown;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One version of the data policy (Política de tratamiento de datos, Ley 1581
 * de 2012). Published versions (number + published_at) are the proof of what
 * each contact message's sender accepted, so they cannot be changed or
 * deleted, only withdrawn once. The single row without a number is the draft
 * edited in the Admin; publishing it turns it into the next version.
 *
 * Draft edits are audited with their whole text (`content` is a regular
 * audited column); publishing and withdrawing each log one `published` /
 * `withdrawn` activity.
 *
 * @property int $id
 * @property int|null $number
 * @property string $content
 * @property CarbonInterface|null $published_at
 * @property int|null $published_by_id
 * @property string|null $published_by_name
 * @property string|null $declaration
 * @property string|null $confirmed_email
 * @property string|null $published_ip
 * @property CarbonInterface|null $withdrawn_at
 * @property int|null $withdrawn_by_id
 * @property string|null $withdrawn_by_name
 * @property string|null $withdrawal_reason
 * @property string|null $withdrawal_declaration
 * @property string|null $withdrawal_confirmed_email
 * @property string|null $withdrawn_ip
 */
class PrivacyPolicyVersion extends Model
{
    use AuditsChanges, HasFactory;

    /**
     * What the publisher accepts before publishing; stored in Spanish with
     * each version, as the record of what was declared.
     */
    public const DECLARATION = 'Declaro que revisé esta versión y autorizo su publicación en nombre de IDEAL 10 S.A.S.';

    /**
     * What the person withdrawing the version in force accepts; stored in
     * Spanish with it, like DECLARATION.
     */
    public const WITHDRAWAL_DECLARATION = 'Declaro que autorizo retirar esta versión en nombre de IDEAL 10 S.A.S. y entiendo que, hasta que se publique una nueva, no habrá política vigente y el formulario de contacto quedará cerrado.';

    /**
     * Where the text says when it takes effect; replaced by the publication
     * date of each version, so the date in the document always matches the
     * real one. Also matched as {{fecha\_vigencia}}: the visual editor escapes
     * the underscore when it saves.
     */
    public const DATE_PLACEHOLDER = '{{fecha_vigencia}}';

    private const DATE_PLACEHOLDER_PATTERN = '/\{\{\s*fecha\\\\?_vigencia\s*\}\}/u';

    /** The only columns a published version may still get, once: its withdrawal. */
    private const WITHDRAWAL_COLUMNS = ['withdrawn_at', 'withdrawn_by_id', 'withdrawn_by_name', 'withdrawal_reason', 'withdrawal_declaration', 'withdrawal_confirmed_email', 'withdrawn_ip'];

    protected $fillable = ['content'];

    protected $casts = [
        'number' => 'integer',
        'published_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (PrivacyPolicyVersion $version): void {
            if ($version->getOriginal('published_at') === null) {
                return;
            }

            $withdrawing = $version->getOriginal('withdrawn_at') === null
                && array_diff(array_keys($version->getDirty()), self::WITHDRAWAL_COLUMNS) === [];

            if (! $withdrawing) {
                throw new LogicException('A published privacy policy version cannot be changed.');
            }
        });

        static::deleting(function (PrivacyPolicyVersion $version): void {
            if ($version->isPublished()) {
                throw new LogicException('A published privacy policy version cannot be deleted.');
            }
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    /**
     * The version in force: the last one published, unless it was withdrawn;
     * then there is none until a new one is published.
     */
    public static function current(): ?self
    {
        $last = static::latest();

        return $last && $last->withdrawn_at === null ? $last : null;
    }

    /** The last version published, in force or withdrawn. */
    public static function latest(): ?self
    {
        return static::published()->orderByDesc('number')->first();
    }

    public static function draft(): ?self
    {
        return static::query()->whereNull('published_at')->first();
    }

    /**
     * Turns the draft into the next version, in force from now. The draft row
     * itself becomes the version, so the next edit starts a new draft.
     * `$confirmedEmail` is where the confirmation code went.
     */
    public static function publish(self $draft, AdminUser $user, ?string $confirmedEmail = null, ?string $ip = null): self
    {
        $attributes = [
            'number' => (int) static::published()->max('number') + 1,
            'published_at' => now(),
            'published_by_id' => $user->id,
            'published_by_name' => $user->name,
            'declaration' => $confirmedEmail ? self::DECLARATION : null,
            'confirmed_email' => $confirmedEmail,
            'published_ip' => $ip,
        ];

        activity()->withoutLogging(fn () => $draft->forceFill($attributes)->save());

        $draft->logLifecycleEvent('published', $user, array_filter([
            'number' => $attributes['number'],
            'confirmed_email' => $confirmedEmail,
            'declaration' => $attributes['declaration'],
        ], fn (mixed $value): bool => $value !== null));

        return $draft;
    }

    /**
     * Withdraws the version in force without deleting it: it stays in the
     * history and as the proof of what earlier messages accepted. From now on
     * there is no policy in force (the contact form closes) until a new
     * version is published.
     */
    public function withdraw(AdminUser $user, string $reason, string $confirmedEmail, ?string $ip = null): self
    {
        $attributes = [
            'withdrawn_at' => now(),
            'withdrawn_by_id' => $user->id,
            'withdrawn_by_name' => $user->name,
            'withdrawal_reason' => $reason,
            'withdrawal_declaration' => self::WITHDRAWAL_DECLARATION,
            'withdrawal_confirmed_email' => $confirmedEmail,
            'withdrawn_ip' => $ip,
        ];

        activity()->withoutLogging(fn () => $this->forceFill($attributes)->save());

        $this->logLifecycleEvent('withdrawn', $user, [
            'withdrawal_reason' => $reason,
            'confirmed_email' => $confirmedEmail,
            'declaration' => self::WITHDRAWAL_DECLARATION,
        ]);

        return $this;
    }

    public function isPublished(): bool
    {
        return $this->getOriginal('published_at') !== null;
    }

    public function isWithdrawn(): bool
    {
        return $this->withdrawn_at !== null;
    }

    /** The version published right before this one. */
    public function predecessor(): ?self
    {
        return $this->number
            ? static::published()->where('number', '<', $this->number)->orderByDesc('number')->first()
            : null;
    }

    /** The version that replaced this one, if any. */
    public function successor(): ?self
    {
        return $this->isPublished()
            ? static::published()->where('number', '>', $this->number)->orderBy('number')->first()
            : null;
    }

    /**
     * @return HasMany<ContactMessage, $this>
     */
    public function contactMessages(): HasMany
    {
        return $this->hasMany(ContactMessage::class);
    }

    /**
     * @return BelongsTo<AdminUser, $this>
     */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'published_by_id');
    }

    /**
     * @return BelongsTo<AdminUser, $this>
     */
    public function withdrawnBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'withdrawn_by_id');
    }

    public static function hasDatePlaceholder(string $content): bool
    {
        return (bool) preg_match(self::DATE_PLACEHOLDER_PATTERN, $content);
    }

    /** The text as HTML, with the effective date written in (published versions). */
    public function html(): string
    {
        $date = $this->published_at
            ? $this->published_at->clone()->setTimezone(config('app.user_timezone'))->locale('es')->translatedFormat('j \\d\\e F \\d\\e Y')
            : '[fecha de publicación]';

        return Markdown::render(preg_replace(self::DATE_PLACEHOLDER_PATTERN, $date, $this->content));
    }

    public function label(): string
    {
        return $this->isPublished() ? __('Versión :number', ['number' => $this->number]) : __('Borrador');
    }

    /**
     * When it was in force, for the Admin: published, replaced (by which
     * version and when), withdrawn or still current. Dates in the user
     * timezone.
     *
     * @return array{number: int|null, publishedAt: string|null, publishedBy: string|null, isCurrent: bool, withdrawnAt: string|null, withdrawnBy: string|null, withdrawalReason: string|null, withdrawalConfirmedEmail: string|null, replacedAt: string|null, replacedBy: int|null, confirmedEmail: string|null, publishedIp: string|null}
     */
    public function lifetime(): array
    {
        $successor = $this->successor();

        return [
            'number' => $this->number,
            'publishedAt' => static::localDate($this->published_at),
            'publishedBy' => $this->published_by_name,
            'isCurrent' => $this->isPublished() && $successor === null && ! $this->isWithdrawn(),
            'withdrawnAt' => static::localDate($this->withdrawn_at),
            'withdrawnBy' => $this->withdrawn_by_name,
            'withdrawalReason' => $this->withdrawal_reason,
            'withdrawalConfirmedEmail' => $this->withdrawal_confirmed_email,
            'replacedAt' => $successor ? static::localDate($successor->published_at) : null,
            'replacedBy' => $successor?->number,
            'confirmedEmail' => $this->confirmed_email,
            'publishedIp' => $this->published_ip,
        ];
    }

    public static function localDate(?CarbonInterface $date): ?string
    {
        return $date?->clone()->setTimezone(config('app.user_timezone'))->format('d/m/Y H:i');
    }

    /**
     * One activity for publishing or withdrawing, with what was declared as
     * the new values. The row itself is saved without logging, so this is
     * the only entry.
     *
     * @param  array<string, mixed>  $values
     */
    private function logLifecycleEvent(string $event, AdminUser $user, array $values): void
    {
        activity($this->auditLogName())
            ->performedOn($this)
            ->causedBy($user)
            ->event($event)
            ->withChanges([
                'attributes' => $values,
                'old' => array_fill_keys(array_keys($values), null),
            ])
            ->log($event);
    }
}
