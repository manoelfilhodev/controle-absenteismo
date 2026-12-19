<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('people',function (Blueprint $table): void {
            $table->date('admitted_on')->nullable();
            $table->string('job_title',150)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people',fn(Blueprint $table)=>$table->dropColumn(['admitted_on','job_title']));
    }
};
