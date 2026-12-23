<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Audit trail for sensitive writable models. Logs old/new values of the
 * business columns, only when something changed, and never the attributes in
 * `NEVER_LOGGED` (secrets, binary blobs, gateway payloads, progress noise).
 *
 * By default every table column is audited except `NEVER_LOGGED` and the ones
 * returned by `auditExcludedAttributes()`. A model can instead whitelist
 * columns by overriding `auditedAttributes()`.
 *
 * @mixin Model
 */
trait AuditsChanges
{
    use LogsActivity;

    /**
     * Attributes that must never reach `activity_log`. Mirrors
     * `activitylog.default_except_attributes` as defense in depth.
     *
     * @var list<string>
     */
    public const NEVER_LOGGED = [
        'password',
        'remember_token',
        'token',
        'barcode_bytes',
        'file',
        'service_data',
        'settings',
        'exception',
        'log_entries',
        'year_amounts',
    ];

    /**
     * @var array<class-string, list<string>>
     */
    private static array $auditedAttributesCache = [];

    /**
     * Changes the model events cannot see (roles and permissions live in
     * pivot tables), by spl_object_id(), added to the model's next
     * created/updated activity.
     *
     * @var array<int, array<string, array{old: mixed, new: mixed}>>
     */
    private static array $pendingAuditChanges = [];

    public function getActivitylogOptions(): LogOptions
    {
        $options = LogOptions::defaults()
            ->logOnly($this->auditedAttributes())
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName($this->auditLogName());

        if ($this->auditIgnoredOnlyChanges() !== []) {
            $options->dontLogIfAttributesChangedOnly($this->auditIgnoredOnlyChanges());
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public function auditedAttributes(): array
    {
        if (isset(self::$auditedAttributesCache[static::class])) {
            return self::$auditedAttributesCache[static::class];
        }

        $columns = $this->getConnection()->getSchemaBuilder()->getColumnListing($this->getTable());

        // The current database does not have the table (a central model read
        // inside a tenant). Keeping that would stop its audit in this process.
        if ($columns === []) {
            return [];
        }

        return self::$auditedAttributesCache[static::class] = array_values(array_diff(
            $columns,
            [
                $this->getKeyName(),
                $this->getCreatedAtColumn(),
                $this->getUpdatedAtColumn(),
                'deleted_at',
                ...self::NEVER_LOGGED,
                ...$this->auditExcludedAttributes(),
            ],
        ));
    }

    /**
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return [];
    }

    /**
     * Updates that touch only these attributes are not logged (progress
     * counters and similar churn).
     *
     * @return list<string>
     */
    protected function auditIgnoredOnlyChanges(): array
    {
        return [];
    }

    public function auditLogName(): string
    {
        return match (true) {
            str_contains(static::class, '\\Treasury\\') => 'treasury',
            str_contains(static::class, '\\HumanResources\\') => 'human_resources',
            str_contains(static::class, '\\DocumentManagement\\') => 'document_management',
            str_contains(static::class, '\\Admin\\'), static::class === Tenant::class => 'settings',
            str_contains(static::class, '\\Site\\') => 'site_content',
            default => 'access',
        };
    }

    /**
     * Writes without an authenticated user (webhooks, jobs, scheduled
     * commands) are marked as system activity. Properties set with
     * `AuditContext::scope()` are added to every activity.
     */
    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        $this->mergePendingAuditChanges($activity);

        $contextProperties = AuditContext::properties();

        if ($contextProperties !== []) {
            $activity->properties = $activity->properties->merge($contextProperties);
        }

        if ($activity->causer_id === null) {
            $activity->properties = $activity->properties->put('source', 'system');
        }
    }

    /**
     * Adds changes that live outside the model's columns (a role's
     * permissions, a user's role) to its next created/updated activity. When
     * the save changes no column there is no such activity:
     * `flushAuditChanges()` then logs them on their own.
     *
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    public function addAuditChanges(array $changes): void
    {
        if ($changes !== []) {
            self::$pendingAuditChanges[spl_object_id($this)] = [...(self::$pendingAuditChanges[spl_object_id($this)] ?? []), ...$changes];
        }
    }

    /**
     * Logs the changes added with `addAuditChanges()` that no model event
     * picked up, as an "updated" activity.
     */
    public function flushAuditChanges(): void
    {
        $changes = self::$pendingAuditChanges[spl_object_id($this)] ?? [];
        unset(self::$pendingAuditChanges[spl_object_id($this)]);

        if ($changes === []) {
            return;
        }

        activity($this->auditLogName())
            ->event('updated')
            ->performedOn($this)
            ->withChanges([
                'attributes' => array_map(fn (array $change): mixed => $change['new'], $changes),
                'old' => array_map(fn (array $change): mixed => $change['old'], $changes),
            ])
            ->log('updated');
    }

    private function mergePendingAuditChanges(Activity $activity): void
    {
        $changes = self::$pendingAuditChanges[spl_object_id($this)] ?? [];

        if ($changes === [] || ! in_array($activity->event, ['created', 'updated'], true)) {
            return;
        }

        unset(self::$pendingAuditChanges[spl_object_id($this)]);

        $logged = collect($activity->attribute_changes ?? []);
        $attributes = [...($logged->get('attributes') ?? []), ...array_map(fn (array $change): mixed => $change['new'], $changes)];
        $old = [...($logged->get('old') ?? []), ...array_map(fn (array $change): mixed => $change['old'], $changes)];

        $activity->attribute_changes = $logged->put('attributes', $attributes)
            ->when($activity->event === 'updated', fn ($collection) => $collection->put('old', $old));
    }
}
