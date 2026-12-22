<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE timer_sessions DROP CONSTRAINT timer_sessions_kind_check');
        DB::statement("ALTER TABLE timer_sessions ADD CONSTRAINT timer_sessions_kind_check CHECK (kind IN ('pomodoro', 'stopwatch', 'break'))");

        // A stopwatch counts up for as long as it takes.
        DB::statement('ALTER TABLE timer_sessions ALTER COLUMN planned_seconds DROP NOT NULL');
        DB::statement("ALTER TABLE timer_sessions ADD CONSTRAINT timer_sessions_stopwatch_check CHECK ((kind = 'stopwatch') = (planned_seconds IS NULL))");
    }

    public function down(): void
    {
        // Keep the tracked time; it becomes manual entries.
        DB::statement("UPDATE time_entries SET timer_session_id = NULL, ended_at = coalesce(ended_at, now()) WHERE timer_session_id IN (SELECT id FROM timer_sessions WHERE kind = 'stopwatch')");
        DB::statement("DELETE FROM timer_sessions WHERE kind = 'stopwatch'");

        DB::statement('ALTER TABLE timer_sessions DROP CONSTRAINT timer_sessions_stopwatch_check');
        DB::statement('ALTER TABLE timer_sessions ALTER COLUMN planned_seconds SET NOT NULL');
        DB::statement('ALTER TABLE timer_sessions DROP CONSTRAINT timer_sessions_kind_check');
        DB::statement("ALTER TABLE timer_sessions ADD CONSTRAINT timer_sessions_kind_check CHECK (kind IN ('pomodoro', 'break'))");
    }
};
