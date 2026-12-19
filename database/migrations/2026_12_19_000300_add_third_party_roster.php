<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('providers',function (Blueprint $table): void {
            $table->id();
            $table->string('name',150)->unique();
        });
        Schema::table('people',function (Blueprint $table): void {
            $table->foreignId('provider_id')->nullable()->constrained('providers');
            $table->string('provider_reference',80)->nullable();
            $table->string('person_badge',20)->nullable()->unique();
        });
        DB::table('people')->select(['id','source_key'])->where('source_key','like','chapa:%')
            ->chunkById(500,function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('people')->where('id',$row->id)->update(['person_badge'=>substr($row->source_key,6)]);
                }
            });
        Schema::table('attendance',function (Blueprint $table): void {
            $table->string('employment_kind',12)->default('own');
        });
    }

    public function down(): void
    {
        Schema::table('attendance',fn(Blueprint $table)=>$table->dropColumn('employment_kind'));
        Schema::table('people',function (Blueprint $table): void {
            $table->dropConstrainedForeignId('provider_id');
            $table->dropUnique(['person_badge']);
            $table->dropColumn(['provider_reference','person_badge']);
        });
        Schema::dropIfExists('providers');
    }
};
