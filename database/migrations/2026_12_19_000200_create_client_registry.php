<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('client_registry',function (Blueprint $table): void {
            $table->id();
            $table->string('name',100)->unique();
            $table->string('slug',100)->unique();
            $table->boolean('is_primary')->default(false);
            $table->boolean('ready')->default(false);
        });
        DB::table('client_registry')->insert(['name'=>'Bombril','slug'=>'bombril','is_primary'=>true,'ready'=>true]);
        Schema::create('master_registry',function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('account_id')->constrained('accounts');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_registry');
        Schema::dropIfExists('client_registry');
    }
};
