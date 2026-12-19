<?php

use App\Models\Account;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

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
