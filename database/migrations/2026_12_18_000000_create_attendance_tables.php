<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('accounts',function (Blueprint $table): void {
            $table->id();
            $table->string('badge',20)->unique();
            $table->string('name',190);
            $table->string('secret_hash');
            $table->string('role',16);
            $table->string('team',190)->nullable()->unique();
            $table->boolean('active')->default(true);
        });
        Schema::create('people',function (Blueprint $table): void {
            $table->id();
            $table->string('source_key')->unique();
            $table->string('name',190);
            $table->string('team',190);
            $table->string('shift',16);
            $table->string('area',150);
            $table->boolean('active')->default(true);
            $table->index(['team','active']);
        });
        Schema::create('closures',function (Blueprint $table): void {
            $table->id();
            $table->date('call_day');
            $table->string('shift',16);
            $table->string('team',190);
            $table->foreignId('author_id')->constrained('accounts');
            $table->string('author_name',190);
            $table->dateTime('saved_at');
            $table->string('delivery',16)->default('disabled');
            $table->text('recipients');
            $table->unique(['call_day','team','shift']);
        });
        Schema::create('attendance',function (Blueprint $table): void {
            $table->foreignId('closure_id')->constrained('closures');
            $table->foreignId('person_id')->constrained('people');
            $table->string('person_name',190);
            $table->string('area',150);
            $table->string('status',30);
            $table->primary(['closure_id','person_id']);
        });
        Schema::create('settings',function (Blueprint $table): void {
            $table->string('name',40)->primary();
            $table->text('value');
        });
    }

    public function down(): void
    {
        foreach (['settings','attendance','closures','people','accounts'] as $table) Schema::dropIfExists($table);
    }
};
