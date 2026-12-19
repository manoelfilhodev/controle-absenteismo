<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class Account extends Authenticatable
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $hidden = ['secret_hash'];
    protected $casts = ['active'=>'boolean'];
    protected $authPasswordName = 'secret_hash';
}
