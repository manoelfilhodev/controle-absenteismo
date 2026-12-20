<?php

namespace App\Http\Middleware;

use App\Support\ClientContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        $account = $request->user();
        if ($account) {
            $expected = $request->session()->get('credential_version');
            if (!$account->active || !is_string($expected) || !hash_equals(hash('sha256',$account->secret_hash),$expected)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('home')->with('message','Entre novamente para continuar.');
            }
        }
        return $next($request);
    }
}
