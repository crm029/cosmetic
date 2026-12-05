<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $legacyAdmin = $user && $user->is_admin && !$user->roles()->exists();
        $isOperator = $user && ($user->is_admin || $user->is_super_admin || $user->roles()->exists());

        if (!$isOperator || (!$legacyAdmin && !$user->is_active)) {
            Log::channel('security')->notice('admin_route_access_denied', [
                'ip' => $request->ip(),
                'path' => $request->path(),
                'user_id' => $user?->id,
            ]);
            return redirect()->route('admin.login');
        }

        if (!$user->totp_enabled_at) {
            return redirect()->route('admin.mfa.setup');
        }

        if (!(bool) $request->session()->get('admin_mfa_verified')) {
            return redirect()->route('admin.mfa.verify');
        }

        return $next($request);
    }
}