<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('planned_leaves',function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('people');
            $table->string('status',20);
            $table->date('starts_on');
            $table->date('returns_on');
            $table->foreignId('created_by')->constrained('accounts');
            $table->dateTime('created_at');
            $table->foreignId('cancelled_by')->nullable()->constrained('accounts');
            $table->dateTime('cancelled_at')->nullable();
            $table->index(['person_id','starts_on','returns_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planned_leaves');
    }
};
