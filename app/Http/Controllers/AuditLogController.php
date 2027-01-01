<?php

namespace App\Http\Controllers;

use App\AdminActivity;
use App\FinancieroModules;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Site\Models\Client;
use App\Site\Models\HelpModule;
use App\Site\Models\PrivacyPolicyVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * Sistema → Auditoría: a read-only browser over the central activity log
 * (`activity_log`), with filters by person, section, action, date range and
 * free text, grouped by local day, 40 entries per page.
 */
class AuditLogController extends Controller
{
    /** Attributes shown as Sí/No. */
    private const BOOLEAN_FIELDS = ['active', 'extra', 'wide', 'must_change_password', 'is_active', 'is_listed', 'published'];

    /** Attributes never worth showing in a change list. */
    private const IGNORED_FIELDS = ['created_at', 'updated_at', 'remember_token', 'guard_name'];

    /** Raw attributes tried, in order, to name a record without its own auditLabel(). */
    private const LABEL_FIELDS = ['name', 'title', 'label', 'number', 'email', 'username'];

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'user' => ['nullable', 'integer'],
            'module' => ['nullable', 'string', Rule::in(array_keys(AdminActivity::MODULES))],
            'event' => ['nullable', 'string', Rule::in(array_keys(AdminActivity::EVENTS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $timezone = config('app.user_timezone');
        $userType = (new AdminUser)->getMorphClass();

        $logs = static::query()
            ->with(['causer', 'subject'])
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $query->where(fn (Builder $query) => $query
                ->whereRaw('CAST(attribute_changes AS CHAR) LIKE ?', ["%{$q}%"])
                ->orWhereRaw('CAST(properties AS CHAR) LIKE ?', ["%{$q}%"])
                ->orWhereHasMorph('causer', [AdminUser::class], fn (Builder $query) => $query->where('name', 'like', "%{$q}%"))))
            ->when($filters['user'] ?? null, fn (Builder $query, int|string $user) => $query->where('causer_type', $userType)->where('causer_id', $user))
            ->when($filters['module'] ?? null, fn (Builder $query, string $module) => $query->where('subject_type', $module))
            ->when($filters['event'] ?? null, fn (Builder $query, string $event) => $query->where('event', $event))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', Carbon::parse($from, $timezone)->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', Carbon::parse($to, $timezone)->endOfDay()->utc()))
            ->latest('created_at')
            ->latest('id')
            ->paginate(40)
            ->withQueryString();

        $lookups = [
            'client_id' => Client::query()->pluck('name', 'id'),
            'entity_id' => Entity::query()->pluck('name', 'id'),
            'help_module_id' => HelpModule::query()->pluck('name', 'id'),
            'financiero_module_id' => collect(FinancieroModules::all()),
        ];

        return Inertia::render('audit-logs/Index', [
            'days' => $logs->getCollection()
                ->groupBy(fn (Activity $log): string => static::localTime($log)->toDateString())
                ->map(fn (Collection $dayLogs): array => [
                    'label' => static::dayLabel(static::localTime($dayLogs->first())),
                    'logs' => $dayLogs->map(fn (Activity $log): array => static::present($log, $lookups))->values(),
                ])->values(),
            'total' => trans_choice(':count registro|:count registros', $logs->total(), ['count' => number_format($logs->total(), 0, ',', '.')]),
            'isEmpty' => $logs->isEmpty(),
            // Laravel's own pagination markup; the page follows its links with Inertia.
            'pagination' => $logs->hasPages() ? (string) $logs->links('pagination::tailwind') : null,
            'filters' => (object) $filters,
            'hasFilters' => collect($filters)->filter()->isNotEmpty(),
            'users' => AdminUser::query()
                ->whereIn('id', static::query()->where('causer_type', $userType)->select('causer_id'))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (AdminUser $user): array => ['id' => $user->id, 'name' => $user->name]),
            'modules' => collect(AdminActivity::MODULES)->map(fn (string $label): string => __($label))->sort(),
            'events' => collect(AdminActivity::EVENTS)->map(fn (string $label): string => __($label)),
        ]);
    }

    /**
     * The central log, whatever the request's tenancy state.
     *
     * @return Builder<Activity>
     */
    private static function query(): Builder
    {
        return Activity::on(config('tenancy.database.central_connection'));
    }

    /** When it happened, in the time zone people read the log in. */
    private static function localTime(Activity $log): Carbon
    {
        return $log->created_at->clone()->timezone(config('app.user_timezone'));
    }

    private static function dayLabel(Carbon $date): string
    {
        $today = now(config('app.user_timezone'));

        if ($date->isSameDay($today)) {
            return __('Hoy');
        }

        if ($date->isSameDay($today->clone()->subDay())) {
            return __('Ayer');
        }

        return Str::ucfirst($date->translatedFormat(__('l j \\d\\e F \\d\\e Y')));
    }

    /**
     * @return array<string, string>
     */
    private static function fieldLabels(): array
    {
        return [
            'name' => __('Nombre'), 'title' => __('Título'), 'label' => __('Etiqueta'), 'url' => __('URL'), 'href' => __('Enlace'),
            'slug' => __('Identificador'), 'logo' => __('Logo subido'), 'client_id' => __('Logo de cliente'), 'order' => __('Orden'),
            'active' => __('Activo'), 'extra' => __('Solo en carrusel'), 'description' => __('Descripción'), 'svg' => __('Ícono SVG'),
            'img' => __('Imagen'), 'original_name' => __('Nombre del archivo'), 'icon' => __('Ícono'), 'number' => __('Número'),
            'type' => __('Tipo'), 'email' => __('Correo'), 'password' => __('Contraseña'),
            'entity_id' => __('Entidad'), 'body' => __('Resumen'), 'wide' => __('Ancho completo'),
            'content' => __('Contenido'), 'username' => __('Usuario'), 'locale' => __('Idioma'),
            'must_change_password' => __('Clave temporal pendiente'),
            'help_module_id' => __('Módulo'), 'financiero_module_id' => __('Módulo de financiero'), 'published' => __('Publicado'),
            'link' => __('Enlace'), 'image' => __('Imagen'), 'importance' => __('Importancia'), 'starts_on' => __('Publicación'), 'ends_on' => __('Fin'),
            'role' => __('Rol'), 'permissions' => __('Permisos'),
            'confirmed_email' => __('Código enviado a'), 'declaration' => __('Declaración'), 'withdrawal_reason' => __('Motivo'),
        ];
    }

    /**
     * @param  array<string, Collection<int|string, string>>  $lookups
     */
    private static function formatValue(string $field, mixed $value, array $lookups): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($field === 'locale') {
            return config('app.admin_locales')[$value] ?? $value;
        }

        if (in_array($field, self::BOOLEAN_FIELDS, true)) {
            return $value ? __('Sí') : __('No');
        }

        if ($field === 'importance') {
            return ['normal' => __('Normal'), 'important' => __('Importante'), 'urgent' => __('Urgente')][$value] ?? $value;
        }

        if (in_array($field, ['starts_on', 'ends_on'], true)) {
            return Carbon::parse($value)->format('d/m/Y');
        }

        if (isset($lookups[$field])) {
            return $lookups[$field][$value] ?? __('#:id (ya no existe)', ['id' => $value]);
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
        }

        return (string) $value;
    }

    /** Long texts show what changed in them (TextDiff.vue) instead of both values. */
    private static function isLong(?string $value): bool
    {
        return $value !== null && (str_contains($value, "\n") || mb_strlen($value) > 300);
    }

    /**
     * Who or what the entry is about: a section action's fixed label
     * (translated), the record's own label, or its name from the logged
     * values when it no longer exists.
     */
    private static function label(Activity $log): ?string
    {
        $label = $log->properties->get('label');

        if (filled($label)) {
            return $log->event === 'reordered' ? __($label) : $label;
        }

        $subject = $log->subject;

        if ($subject instanceof Model && method_exists($subject, 'auditLabel')) {
            return $subject->auditLabel();
        }

        $values = [
            ...($subject instanceof Model ? $subject->getAttributes() : []),
            ...($log->attribute_changes?->get('old') ?? []),
            ...($log->attribute_changes?->get('attributes') ?? []),
        ];

        foreach (self::LABEL_FIELDS as $field) {
            if (filled($values[$field] ?? null) && is_scalar($values[$field])) {
                return (string) $values[$field];
            }
        }

        return $log->subject_id !== null ? '#'.$log->subject_id : null;
    }

    /**
     * A published data policy version: its text against the previous
     * version's, from the versions themselves (they never change).
     *
     * @return list<array{field: string, before: string|null, after: string|null, long: bool, truncated: bool}>
     */
    private static function publishedText(Activity $log): array
    {
        if ($log->event !== 'published' || $log->subject_type !== (new PrivacyPolicyVersion)->getMorphClass()) {
            return [];
        }

        $version = $log->subject;

        if (! $version instanceof PrivacyPolicyVersion || ! $version->isPublished()) {
            return [];
        }

        $previous = $version->predecessor();

        return [[
            'field' => $previous ? __('Texto (frente a la v:number)', ['number' => $previous->number]) : __('Texto'),
            'before' => $previous?->content,
            'after' => $version->content,
            'long' => true,
            'truncated' => false,
        ]];
    }

    /**
     * The changed fields of an entry, before and after, ready to show.
     *
     * @param  array<string, Collection<int|string, string>>  $lookups
     * @return Collection<int, array{field: string, before: string|null, after: string|null, long: bool, truncated: bool}>
     */
    private static function changes(Activity $log, array $lookups): Collection
    {
        $labels = static::fieldLabels();
        $new = $log->attribute_changes?->get('attributes') ?? [];
        $old = $log->attribute_changes?->get('old') ?? [];

        // A deletion logs the values the record had.
        if ($log->event === 'deleted' && $old === []) {
            [$old, $new] = [$new, []];
        }

        return collect(array_keys($old + $new))
            ->reject(fn (string $field): bool => in_array($field, self::IGNORED_FIELDS, true) || $field === 'id')
            ->map(function (string $field) use ($old, $new, $labels, $lookups): array {
                $before = static::formatValue($field, $old[$field] ?? null, $lookups);
                $after = static::formatValue($field, $new[$field] ?? null, $lookups);

                return [
                    'field' => $labels[$field] ?? $field,
                    'before' => $before,
                    'after' => $after,
                    'long' => static::isLong($before) || static::isLong($after),
                    'truncated' => false,
                ];
            })
            ->reject(fn (array $change): bool => $change['before'] === null && $change['after'] === null)
            ->values();
    }

    /**
     * One log entry, ready to show (audit-logs/Index.vue).
     *
     * @param  array<string, Collection<int|string, string>>  $lookups
     * @return array<string, mixed>
     */
    private static function present(Activity $log, array $lookups): array
    {
        $labels = static::fieldLabels();
        $time = static::localTime($log);
        $userName = match (true) {
            $log->causer instanceof AdminUser => $log->causer->name,
            $log->causer instanceof IdentityAccount => $log->causer->name ?: $log->causer->email,
            default => null,
        };
        $label = static::label($log);
        $changes = collect(static::publishedText($log))->concat(static::changes($log, $lookups))->values();
        $changedFields = $log->event === 'updated' ? array_keys($log->attribute_changes?->get('attributes') ?? []) : [];

        return [
            'id' => $log->id,
            'time' => $time->format('H:i'),
            'datetime' => $log->created_at->toIso8601String(),
            'fullTime' => $time->format('d/m/Y H:i:s'),
            'initial' => $userName ? Str::upper(Str::substr($userName, 0, 1)) : '?',
            'userName' => $userName ?? __('Sin identificar'),
            'event' => $log->event,
            'eventLabel' => isset(AdminActivity::EVENTS[$log->event]) ? __(AdminActivity::EVENTS[$log->event]) : $log->event,
            'attempted' => $label ?: __('(vacío)'),
            'module' => $log->subject_type ? (isset(AdminActivity::MODULES[$log->subject_type]) ? __(AdminActivity::MODULES[$log->subject_type]) : $log->subject_type) : null,
            'hasLabel' => filled($label),
            'displayLabel' => $label,
            'changedFields' => $changedFields !== []
                ? __('Cambió: :fields', ['fields' => collect($changedFields)->map(fn (string $field): string => Str::lower($labels[$field] ?? $field))->join(', ', __(' y '))])
                : null,
            'changes' => $changes,
            'ip' => $log->properties->get('ip'),
            'userAgent' => $log->properties->get('user_agent'),
        ];
    }
}
