<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class Account extends Authenticatable
{
    public const ROLES = [
        'leader'=>'Líder',
        'analyst'=>'Analista',
        'supervisor'=>'Supervisor',
        'coordinator'=>'Coordenador',
        'manager'=>'Gerente',
        'hr'=>'RH',
        'admin'=>'Administrador',
    ];

    public const CALL_ROLES = ['leader','analyst'];

    public const CORRECTION_ROLES = ['admin','manager','coordinator','supervisor'];

    public $timestamps = false;
    protected $guarded = ['id'];
    protected $hidden = ['secret_hash'];
    protected $casts = ['active'=>'boolean','must_change_password'=>'boolean'];
    protected $authPasswordName = 'secret_hash';
}
