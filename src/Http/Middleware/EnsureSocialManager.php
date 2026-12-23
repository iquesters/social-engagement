<?php

namespace Iquesters\SocialEngagement\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Iquesters\SocialEngagement\Support\SocialAccess;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gallery's admin pages: super-admins and org-admins. Which organisation each may change is
 * checked again in the controllers. Auto-registered as `ensure.social.manager`.
 */
class EnsureSocialManager
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(SocialAccess::isPlatformAdmin($request->user()) || SocialAccess::organisationIds($request->user()) !== [], 403);

        return $next($request);
    }
}
