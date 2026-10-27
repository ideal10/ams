<?php

namespace App\Private\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Private\Models\PrivateUser;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'log_name' => ['nullable', 'string', 'max:50'],
            'subject_type' => ['nullable', 'string', 'max:255'],
            'event' => ['nullable', 'string', 'max:50'],
            'causer_id' => ['nullable', 'string', 'max:26'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'property_mutation_id' => ['nullable', 'string', 'max:26'],
        ]);

        $activities = Activity::query()
            ->with('causer')
            ->when($filters['log_name'] ?? null, fn ($query, $logName) => $query->where('log_name', $logName))
            ->when($filters['subject_type'] ?? null, fn ($query, $type) => $query->where('subject_type', $type))
            ->when($filters['event'] ?? null, fn ($query, $event) => $query->where('event', $event))
            ->when($filters['causer_id'] ?? null, fn ($query, $causerId) => $query->where('causer_id', $causerId))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($filters['property_mutation_id'] ?? null, fn ($query, $id) => $query->where('properties->property_mutation_id', $id))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Activity $activity): array => [
                'id' => $activity->id,
                'created_at' => $activity->created_at?->toIso8601String(),
                'log_name' => $activity->log_name,
                'event' => $activity->event,
                'description' => $activity->description,
                'subject_type' => $this->subjectLabel($activity->subject_type),
                'subject_id' => $activity->subject_id,
                'causer' => $activity->causer?->name,
                'is_system' => $activity->causer_id === null,
                'changes' => $this->changes($activity),
                'properties' => $activity->properties?->except('source')->all() ?? [],
            ]);

        return Inertia::render('audit/activity-log/Index', [
            'activities' => $activities,
            'filters' => $filters,
            'options' => [
                'log_names' => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name')->filter()->values(),
                'events' => Activity::query()->distinct()->orderBy('event')->pluck('event')->filter()->values(),
                'subject_types' => Activity::query()->distinct()->pluck('subject_type')->filter()
                    ->map(fn (string $type): array => ['value' => $type, 'label' => $this->subjectLabel($type)])
                    ->sortBy('label')->values(),
                'causers' => PrivateUser::query()->orderBy('name')->get(['id', 'name']),
            ],
        ]);
    }

    /**
     * Class names never reach the UI: subjects are shown with a Spanish label.
     */
    private function subjectLabel(?string $type): ?string
    {
        if ($type === null) {
            return null;
        }

        $key = 'private.audit.subjects.'.Str::snake(class_basename($type));
        $label = __($key);

        return $label === $key ? class_basename($type) : $label;
    }

    /**
     * @return list<array{attribute: string, old: mixed, new: mixed}>
     */
    private function changes(Activity $activity): array
    {
        $new = $activity->attribute_changes['attributes'] ?? [];
        $old = $activity->attribute_changes['old'] ?? [];

        return collect(array_keys($new + $old))
            ->map(fn (string $attribute): array => [
                'attribute' => $attribute,
                'old' => $old[$attribute] ?? null,
                'new' => $new[$attribute] ?? null,
            ])
            ->all();
    }
}
