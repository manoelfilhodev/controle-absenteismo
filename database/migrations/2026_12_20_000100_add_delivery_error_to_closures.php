<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('closures',fn(Blueprint $table)=>$table->string('delivery_error',190)->nullable());
    }

    public function down(): void
    {
        Schema::table('closures',fn(Blueprint $table)=>$table->dropColumn('delivery_error'));
    }
};
