<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LogAdminActivity
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (
            ! $request->user()
            || $request->isMethodSafe()
            || $request->attributes->get('audit_logged')
            || ! $request->is('admin/*')
            || ($request->hasSession() && $request->session()->has('errors'))
        ) {
            return $response;
        }

        $routeName = $request->route()?->getName();
        $action = is_string($routeName) && $routeName !== ''
            ? $routeName
            : strtolower($request->method()).'.'.$request->path();

        $this->audit->record(
            $request,
            mb_substr($action, 0, 80),
            strtoupper($request->method()).' '.$request->path().' ('.$response->getStatusCode().')',
            null,
            [
                'method' => $request->method(),
                'status' => $response->getStatusCode(),
                'input' => $this->audit->sanitize($request->except(['_token', '_method'])),
            ],
        );

        return $response;
    }
}
