<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOrganization
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // User must be authenticated.
        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        // User account must be active.
        if (!$user->is_active) {
            return response()->json([
                'message' => 'Your account is inactive. Please contact your organization administrator.',
            ], 403);
        }

        // Platform admins must use platform routes.
        if ($user->is_platform_admin) {
            return response()->json([
                'message' => 'Platform administrators cannot access organization routes.',
            ], 403);
        }

        // User must belong to an organization.
        if (!$user->organization_id) {
            return response()->json([
                'message' => 'You are not assigned to an organization.',
            ], 403);
        }

        $organization = $user->organization;

        // Organization must exist and be active.
        if (!$organization || $organization->status !== 'active') {
            return response()->json([
                'message' => 'Your organization is inactive or unavailable.',
            ], 403);
        }

        // Make the organization available to downstream code.
        $request->attributes->set('organization', $organization);

        return $next($request);
    }
}
