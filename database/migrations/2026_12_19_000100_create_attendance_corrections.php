<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('attendance_corrections',function (Blueprint $table): void {
            $table->id();
            $table->foreignId('closure_id')->constrained('closures');
            $table->foreignId('person_id')->constrained('people');
            $table->foreignId('author_id')->constrained('accounts');
            $table->string('author_name',190);
            $table->string('previous_status',30);
            $table->string('new_status',30);
            $table->string('reason',500);
            $table->dateTime('corrected_at');
            $table->index(['closure_id','person_id','id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
    }
};
