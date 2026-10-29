<?php

namespace App\Private\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Private\Navigation\NavigationBuilder;
use App\Private\Navigation\PendingWork;
use App\Private\Support\Audit\ActivitySubjectLabel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * The staff entry point: the modules the user can open, the work waiting on
 * them and what they did last.
 */
class DashboardController extends Controller
{
    public const RECENT_ACTIVITY_LIMIT = 10;

    public function index(Request $request, NavigationBuilder $navigation, PendingWork $pendingWork): Response
    {
        $user = $request->user('private');
        $activityLog = 'private.audit.activity_log.index';

        return Inertia::render('Dashboard', [
            'modules' => $navigation->modules($user),
            'pendingWork' => Inertia::defer(fn (): array => $pendingWork->for($user)),
            'recentActivity' => Inertia::defer(fn (): array => Activity::query()
                ->causedBy($user)
                ->latest('id')
                ->limit(self::RECENT_ACTIVITY_LIMIT)
                ->get()
                ->map(fn (Activity $activity): array => [
                    'id' => $activity->id,
                    'created_at' => $activity->created_at?->toIso8601String(),
                    'event' => $activity->event,
                    'description' => $activity->description,
                    'subject_type' => ActivitySubjectLabel::for($activity->subject_type),
                    'subject_id' => $activity->subject_id,
                ])
                ->all()),
            'activityLogHref' => $navigation->canReach($user, $activityLog)
                ? route($activityLog, ['causer_id' => $user->getKey()], false)
                : null,
        ]);
    }
}
