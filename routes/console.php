<?php

use App\Models\Account;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

Artisan::command('attendance:admin {badge} {name}', function (): int {
    $badge = trim($this->argument('badge'));
    $name = trim($this->argument('name'));
    if (!badge($badge) || $name==='' || mb_strlen($name)>190 || Account::where('badge',$badge)->exists()) {
        $this->error('Informe um crachá disponível e um nome válido.');
        return 1;
    }
    $password = $this->secret('Senha da gestão');
    if (!is_string($password) || strlen($password)<12 || strlen($password)>72) {
        $this->error('A senha deve ter entre 12 e 72 bytes.');
        return 1;
    }
    Account::create(['badge'=>$badge,'name'=>$name,'role'=>'admin','secret_hash'=>Hash::make($password),'active'=>true]);
    $this->info('Conta da gestão criada.');
    return 0;
})->purpose('Cadastrar o primeiro acesso da gestão');


Artisan::command('attendance:master {badge}', function (): int {
    $account = Account::where('badge',$this->argument('badge'))->where('active',true)->where('role','admin')->where('must_change_password',false)->first();
    if (!$account) {
        $this->error('Informe o crachá de uma conta ativa de administrador do cliente original.');
        return 1;
    }
    $existing = DB::table('master_registry')->where('id',1)->value('account_id');
    if ($existing) {
        if ((int)$existing===(int)$account->id) {
            $this->info('Essa conta já é o acesso mestre.');
            return 0;
        }
        $this->error('Já há uma conta mestre registrada.');
        return 1;
    }
    $password = $this->secret('Senha atual do administrador');
    if (!is_string($password) || !Hash::check($password,$account->secret_hash)) {
        $this->error('Senha incorreta.');
        return 1;
    }
    DB::table('master_registry')->insert(['id'=>1,'account_id'=>$account->id]);
    $this->info('Acesso mestre ativado.');
    return 0;
})->purpose('Ativar o primeiro acesso mestre com a senha do administrador');

Artisan::command('attendance:migrate-clients', function (): int {
    $context = app(\App\Support\ClientContext::class);
    foreach ($context->clients()->where('is_primary',false) as $client) {
        $this->info('Atualizando '.$client->name.'…');
        $context->activate($client);
        if ($context->migrateCurrent()!==0) {
            $this->error('Falha ao atualizar '.$client->name.'.');
            $this->line(Artisan::output());
            return 1;
        }
    }
    $this->info('Bases adicionais atualizadas.');
    return 0;
})->purpose('Aplica as migrations operacionais aos clientes adicionais');
