<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        abort_unless($user && $user->is_active, 403);

        if ($user->is_super_admin) {
            return $next($request);
        }

        // Compatibility for legacy administrators created before role assignment.
        // They retain operational access, but never receive user/security control.
        if ($user->is_admin && !$user->roles()->exists()
            && !in_array($permission, ['users.manage', 'security.manage'], true)) {
            return $next($request);
        }

        abort_unless($user->hasPermission($permission), 403);

        return $next($request);
    }
}