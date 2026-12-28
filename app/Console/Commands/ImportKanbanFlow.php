<?php

namespace App\Console\Commands;

use App\Enums\TaskColor;
use App\Import\KanbanFlowImport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportKanbanFlow extends Command
{
    protected $signature = 'app:import-kanbanflow
        {email : Whose board to import into}
        {--timezone= : The timezone the old app wrote its times in. Defaults to APP_USER_TIMEZONE}
        {--until= : When the old app switched to APP_USER_TIMEZONE, with an offset (e.g. "2026-11-30 19:59+00")}
        {--color=* : An old color to import as one of this app\'s, as old:new (e.g. custom1:brown)}
        {--replace : Delete the board\'s cards, time, projects and planned days first}
        {--dry-run : Show what would be imported without saving it}';

    protected $description = 'Import cards, time, projects and planned days from the kanbanflow database connection.';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('There is no user with that email address. Create one with app:create-user.');

            return self::FAILURE;
        }

        $timezone = $this->option('timezone') ?? config()->string('app.user_timezone');

        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            $this->error("Unknown timezone \"{$timezone}\".");

            return self::FAILURE;
        }

        $colors = [];

        foreach ((array) $this->option('color') as $pair) {
            [$old, $new] = array_pad(explode(':', strtolower((string) $pair), 2), 2, '');
            $color = TaskColor::tryFrom($new);

            if ($old === '' || ! $color) {
                $this->error("--color takes old:new with one of this app's colors, not \"{$pair}\".");

                return self::FAILURE;
            }

            $colors[$old] = $color;
        }

        $cards = $user->tasks()->count();
        $entries = $user->timeEntries()->count();

        if ($cards + $entries > 0) {
            if (! $this->option('replace')) {
                $this->error("This board already has {$cards} cards and {$entries} time entries. Use --replace to delete them first.");

                return self::FAILURE;
            }

            if (! $this->option('dry-run') && ! $this->confirm("Delete all {$cards} cards, {$entries} time entries, projects and planned days of {$user->email}?")) {
                return self::FAILURE;
            }
        }

        $import = new KanbanFlowImport(
            DB::connection('kanbanflow'),
            $user,
            $timezone,
            $this->option('until') ? CarbonImmutable::parse($this->option('until')) : null,
            $colors,
        );

        DB::beginTransaction();

        try {
            if ($this->option('replace')) {
                $user->timerSessions()->delete();
                $user->tasks()->delete();
                $user->projects()->delete();
                $user->estimates()->delete();
            }

            $result = $import->run();
            $this->option('dry-run') ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }

        $this->table(['', 'Imported'], array_map(null, array_keys($result['counts']), $result['counts']));
        $this->line(sprintf(
            'Hours in the old app: %.1f. Hours here: %.1f.',
            $result['sourceSeconds'] / 3600,
            $result['importedSeconds'] / 3600,
        ));
        $this->info($this->option('dry-run') ? 'Dry run: nothing was saved.' : 'Import finished.');

        return self::SUCCESS;
    }
}
