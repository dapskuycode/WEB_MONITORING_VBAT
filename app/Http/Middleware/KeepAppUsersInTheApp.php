<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Students and technicians use the app. Web account settings, passkeys and two-factor are for staff only, so nobody
 * holding an app account can add a credential on the web that survives a password reset by the owner of the address.
 */
class KeepAppUsersInTheApp
{
    /**
     * @param  Closure(Request): (Response)  $next
     * @param  string  $scope  "route" on the settings routes, "fortify" in the web group for the routes Fortify registers
     */
    public function handle(Request $request, Closure $next, string $scope = 'route'): Response
    {
        $user = $request->user();
        $applies = $scope === 'route' || $request->is('user/*', 'passkeys/confirm', 'passkeys/confirm/*');

        if ($applies && $user !== null && ! $user->isStaff()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Pengaturan akun ada di aplikasi VBAT Ponsel.'], 403)
                : redirect()->route('student.app');
        }

        return $next($request);
    }
}
