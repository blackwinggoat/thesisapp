<?php

namespace App\Http\Middleware;

use Closure;

class EnsureLecturerTitleProposalsEnabled
{
    public function handle($request, Closure $next)
    {
        if (!config('thesis.lecturer_title_proposals_enabled', false)) {
            return response('Fitur usulan judul dosen dinonaktifkan sementara.', 404);
        }

        return $next($request);
    }
}
