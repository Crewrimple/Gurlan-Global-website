<?php

namespace App\Http\Middleware;

use App\Services\Mail\MailboxSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMailboxSession
{
    public function __construct(private readonly MailboxSession $session) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->session->isAuthenticated()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('webmail.session_expired'), 'login' => route('webmail.login')], 401);
            }

            return redirect()->route('webmail.login');
        }

        return $next($request);
    }
}
