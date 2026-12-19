<?php

use App\Models\Account;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Gate;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/');
        $middleware->trimStrings(except: ['pin']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {})
    ->create();

$app->booted(fn()=>Gate::define('manage-attendance', fn(Account $account)=>$account->active && $account->role==='admin'));

return $app;
