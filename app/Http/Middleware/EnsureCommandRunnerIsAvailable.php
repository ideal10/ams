<?php

namespace App\Http\Middleware;

use App\Models\AdminUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 for the command runner unless the Admin user is allowed to
 * use it (any Admin user, unless `admin.command_runner.users` lists some).
 */
class EnsureCommandRunnerIsAvailable
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::allows($request->user('admin')), 404);

        return $next($request);
    }

    public static function allows(?AdminUser $user): bool
    {
        if ($user === null) {
            return false;
        }

        $users = config('admin.command_runner.users', []);

        return $users === [] || in_array($user->username, $users, true);
    }
}
