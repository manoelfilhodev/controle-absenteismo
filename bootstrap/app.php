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
        $middleware->web(append: [App\Http\Middleware\SelectClient::class]);
        $middleware->trimStrings(except: ['pin','master_password','temporary_password']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['pin','master_password','temporary_password']);
    })
    ->create();

$app->singleton(App\Support\ClientContext::class);

$app->booted(function (): void {
    Gate::before(fn(Account $account)=>$account->must_change_password ? false : null);
    Gate::define('manage-attendance', fn(Account $account)=>$account->active && $account->role==='admin');
    Gate::define('view-attendance', fn(Account $account)=>$account->active && in_array($account->role,[...Account::CORRECTION_ROLES,'hr'],true));
    Gate::define('correct-attendance', fn(Account $account)=>$account->active && in_array($account->role,[...Account::CORRECTION_ROLES,'hr'],true));
    Gate::define('transfer-team', fn(Account $account)=>$account->active && (
        in_array($account->role,['coordinator','supervisor'],true)
        || app(App\Support\ClientContext::class)->authorizedMaster(request())!==null
    ));
    Gate::define('schedule-leave', fn(Account $account)=>$account->active && in_array($account->role,['admin','hr'],true));
    Gate::define('manage-headcount', fn(Account $account)=>$account->active && in_array($account->role,['admin','hr'],true));
    Gate::define('register-accounts', fn(Account $account)=>$account->active && in_array($account->role,['admin','hr'],true));
});

return $app;
