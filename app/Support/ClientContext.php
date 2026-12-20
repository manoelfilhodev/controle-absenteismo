<?php

namespace App\Support;

use App\Models\Account;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ClientContext
{
    private string $centralName;
    private ?object $client = null;

    public function __construct()
    {
        $this->centralName = DB::getDefaultConnection();
    }

    public function central(): Connection
    {
        return DB::connection($this->centralName);
    }

    public function clients(): Collection
    {
        return $this->central()->table('client_registry')->where('ready',true)->orderBy('name')->get();
    }

    public function current(): object
    {
        return $this->client ??= $this->central()->table('client_registry')->where('is_primary',true)->firstOrFail();
    }

    public function activate(object $client): void
    {
        $this->client = $client;
        if ($client->is_primary) {
            DB::setDefaultConnection($this->centralName);
            return;
        }
        $configuration = config('database.connections.'.$this->centralName);
        $configuration['prefix'] = 'c'.(int)$client->id.'_';
        $configuration['prefix_indexes'] = true;
        config(['database.connections.tenant_runtime'=>$configuration]);
        DB::purge('tenant_runtime');
        DB::setDefaultConnection('tenant_runtime');
    }

    public function migrateCurrent(): int
    {
        $files = [
            '2026_12_18_000000_create_attendance_tables.php',
            '2026_12_19_000000_add_headcount_details_to_people.php',
            '2026_12_19_000100_create_attendance_corrections.php',
            '2026_12_19_000300_add_third_party_roster.php',
            '2026_12_19_000400_create_planned_leaves.php',
            '2026_12_20_000000_add_first_access_to_accounts.php',
            '2026_12_20_000100_add_delivery_error_to_closures.php',
            '2026_12_20_000200_allow_shared_team_access.php',
        ];
        return \Illuminate\Support\Facades\Artisan::call('migrate',[
            '--database'=>DB::getDefaultConnection(),
            '--path'=>array_map(fn($file)=>database_path('migrations/'.$file),$files),
            '--realpath'=>true,'--force'=>true,'--no-interaction'=>true,
        ]);
    }

    public function master(): ?Account
    {
        $id = $this->central()->table('master_registry')->where('id',1)->value('account_id');
        return $id ? Account::on($this->centralName)->whereKey($id)->where('active',true)->where('role','admin')->where('must_change_password',false)->first() : null;
    }

    public function authorizedMaster(Request $request): ?Account
    {
        $id = $request->session()->get('master_id');
        if (!$id || !$request->user()?->active) return null;
        $master = $this->master();
        return $master && (string)$master->id===(string)$id ? $master : null;
    }

    public function localMaster(Account $master): Account
    {
        if ($this->current()->is_primary) return $master;
        return Account::firstOrCreate(['badge'=>$master->badge], [
            'name'=>$master->name,'role'=>'admin','active'=>true,
            'secret_hash'=>\Illuminate\Support\Facades\Hash::make(bin2hex(random_bytes(32))),
        ]);
    }
}
