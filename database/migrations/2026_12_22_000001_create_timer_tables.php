<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One countdown: a pomodoro or a break. Switching task keeps the same
        // session, so the countdown carries on.
        Schema::create('timer_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->integer('planned_seconds');
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'started_at']);
        });

        DB::statement("ALTER TABLE timer_sessions ADD CONSTRAINT timer_sessions_kind_check CHECK (kind IN ('pomodoro', 'break'))");
        DB::statement('ALTER TABLE timer_sessions ADD CONSTRAINT timer_sessions_planned_check CHECK (planned_seconds > 0)');
        DB::statement('ALTER TABLE timer_sessions ADD CONSTRAINT timer_sessions_order_check CHECK (ended_at IS NULL OR ended_at >= started_at)');
        DB::statement('CREATE UNIQUE INDEX timer_sessions_one_running_per_user ON timer_sessions (user_id) WHERE ended_at IS NULL');

        // The time each task got out of a session. Breaks have none.
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('timer_session_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            // Null while running.
            $table->integer('seconds')->nullable()->storedAs('floor(extract(epoch from ended_at - started_at))::integer');
            $table->timestampsTz();

            $table->index(['user_id', 'started_at']);
            $table->index('task_id');
            $table->index('timer_session_id');
        });

        DB::statement('ALTER TABLE time_entries ADD CONSTRAINT time_entries_order_check CHECK (ended_at IS NULL OR ended_at >= started_at)');
        DB::statement('CREATE UNIQUE INDEX time_entries_one_running_per_user ON time_entries (user_id) WHERE ended_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('timer_sessions');
    }
};
