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

$app->booted(function (): void {
    Gate::define('manage-attendance', fn(Account $account)=>$account->active && $account->role==='admin');
    Gate::define('view-attendance', fn(Account $account)=>$account->active && in_array($account->role,[...Account::CORRECTION_ROLES,'hr'],true));
    Gate::define('correct-attendance', fn(Account $account)=>$account->active && in_array($account->role,Account::CORRECTION_ROLES,true));
    Gate::define('register-accounts', fn(Account $account)=>$account->active && in_array($account->role,['admin','hr'],true));
});

return $app;
