<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const BEFORE = ['white', 'yellow', 'green', 'blue', 'purple', 'red', 'orange', 'magenta', 'cyan', 'brown'];

    private const ADDED = ['lime', 'teal', 'indigo', 'violet', 'slate'];

    /** The palette is a check on both tables, so that it has to be widened with the enum. */
    public function up(): void
    {
        $this->allow([...self::BEFORE, ...self::ADDED]);
    }

    /** Fails while a card or a project still has one of the added colors. */
    public function down(): void
    {
        $this->allow(self::BEFORE);
    }

    /** @param  list<string>  $colors */
    private function allow(array $colors): void
    {
        $list = "'".implode("', '", $colors)."'";

        foreach (['tasks', 'projects'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_color_check");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_color_check CHECK (color IN ({$list}))");
        }
    }
};
