<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The working time planned for one day on the user's calendar. */
    public function up(): void
    {
        Schema::create('estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->integer('seconds');
            $table->timestampsTz();

            $table->unique(['user_id', 'date']);
        });

        DB::statement('ALTER TABLE estimates ADD CONSTRAINT estimates_seconds_check CHECK (seconds BETWEEN 0 AND 86400)');
    }

    public function down(): void
    {
        Schema::dropIfExists('estimates');
    }
};
