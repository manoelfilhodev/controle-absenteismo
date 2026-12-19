<?php

namespace App\Http\Middleware;

use App\Support\ClientContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SelectClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(ClientContext::class);
        $id = $request->session()->get('client_id');
        if ($id) {
            $client = $context->central()->table('client_registry')->where('id',$id)->where('ready',true)->first();
            if (!$client) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('home');
            }
            $context->activate($client);
        }
        return $next($request);
    }
}
