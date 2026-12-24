<?php

namespace Database\Seeders;

use App\Board\DefaultBoard;
use App\Enums\TaskColor;
use App\Enums\TimerKind;
use App\Models\Column;
use App\Models\Task;
use App\Models\User;
use App\Timer\Timer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Makes the local test account look as if it had been used for a year and a
 * half: test@example.com / password. This replaces everything in that account,
 * and leaves the others alone.
 *
 * The days are played through on the user's clock and written in one go. The
 * same date always gives the same data. All names are made up.
 *
 * @phpstan-type Card array{name: string, color: TaskColor, description: string|null, subTasks: list<string>, createdAt: CarbonImmutable, completedAt: CarbonImmutable|null, remaining: int}
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'test@example.com';

    private const MAIN = TaskColor::Blue;

    private const SECOND = TaskColor::Cyan;

    private const EXTRAS = TaskColor::Orange;

    private const PLANNING = TaskColor::Yellow;

    private const LEARNING = TaskColor::Purple;

    private const HEALTH = TaskColor::Green;

    /** Names that are hard on a layout or an export. They turn up in the last two weeks. */
    private const AWKWARD_NAMES = [
        'Search: fix "no results", commas, and other odd input',
        '在庫画面の改善と週報の下書き',
        'Checkout: find out why the discount is a cent off when an order has more than one voucher, a gift card and a partial refund in a different currency',
    ];

    private Randomizer $random;

    private CarbonImmutable $now;

    /** @var array<int, Card> */
    private array $cards = [];

    /** @var array<string, int> The unfinished card of each project, by colour. */
    private array $open = [];

    /** @var array<string, list<string>> Card names still to come, by colour. */
    private array $backlog = [];

    /** @var list<string> */
    private array $awkward = self::AWKWARD_NAMES;

    /** @var list<array{kind: TimerKind, planned: int|null, start: CarbonImmutable, end: CarbonImmutable}> */
    private array $sessions = [];

    /** @var list<array{card: int, session: int|null, start: CarbonImmutable, end: CarbonImmutable}> */
    private array $entries = [];

    /** @var array<string, int> Seconds by date. */
    private array $estimates = [];

    public function run(int $months = 18): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data is for local use only.');
        }

        $this->random = new Randomizer(new Mt19937(2026));
        $this->now = CarbonImmutable::now(config()->string('app.user_timezone'))->startOfSecond();

        $this->playThrough($this->now->startOfMonth()->subMonths($months));

        DB::transaction(function () {
            $user = $this->emptyAccount();
            $this->saveBoard($user);
            $this->saveHistory($user, $this->saveCards($user));
        });
    }

    // ---- Playing through the days

    private function playThrough(CarbonImmutable $first): void
    {
        for ($day = $first; $day <= $this->now->endOfMonth(); $day = $day->addDay()) {
            $planned = $this->plannedSeconds($day);

            // Now and then a day is not planned, but worked on all the same.
            if (! $this->chance(3)) {
                $this->estimates[$day->toDateString()] = $planned;
            }

            if ($day <= $this->now) {
                $this->playDay($day, $planned);
            }
        }
    }

    private function plannedSeconds(CarbonImmutable $day): int
    {
        $hours = match (true) {
            $this->isHoliday($day), $day->isSunday() => 0,
            $day->isSaturday() => $this->pick([0, 0, 0, 1, 2]),
            default => $this->pick([4, 5, 5.5, 6, 6, 6, 6.5, 7]),
        };

        return (int) ($hours * 3600);
    }

    private function isHoliday(CarbonImmutable $day): bool
    {
        $date = $day->format('m-d');

        return ($date >= '08-10' && $date <= '08-21') || $date === '12-25' || $date >= '12-28' || $date === '01-01';
    }

    private function playDay(CarbonImmutable $day, int $planned): void
    {
        $clock = $day->setTime(8, 30)->addSeconds($this->between(0, 50 * 60));

        if ($planned > 0) {
            $clock = $this->writeDiary($day, $clock);

            // A sick day keeps its plan.
            if (! $this->chance(2)) {
                $clock = $this->work($clock, (int) ($planned * $this->between(82, 112) / 100));
            }
        }

        $evening = $clock->addMinutes(20)->max($day->setTime(18, 30));

        if ($this->chance(45)) {
            $end = $evening->addSeconds($this->between(25 * 60, 55 * 60));

            if ($end <= $this->now) {
                $card = $this->addCard($this->pick(['Run', 'Run', 'Swim', 'Stretching', 'Gym']), self::HEALTH, $evening, 1);
                $this->track(TimerKind::Stopwatch, $evening, $end, [[$card, $evening, $end]]);
            }

            $evening = $end->addMinutes(20);
        }

        if ($this->chance($day->isWeekend() ? 40 : 25)) {
            $this->pomodoro($evening, self::LEARNING, 1);
        }
    }

    private function writeDiary(CarbonImmutable $day, CarbonImmutable $clock): CarbonImmutable
    {
        $end = $clock->addSeconds($this->between(9 * 60, 24 * 60));

        if ($end <= $this->now) {
            $card = $this->addCard('Diary: '.$day->toDateString(), self::PLANNING, $clock, 1);
            $this->track(TimerKind::Pomodoro, $clock, $end, [[$card, $clock, $end]]);
        }

        return $end->addSeconds($this->between(60, 600));
    }

    /** Work for about so many seconds, with breaks and lunch. */
    private function work(CarbonImmutable $clock, int $target): CarbonImmutable
    {
        $project = match (true) {
            $this->chance(18) => self::SECOND,
            $this->chance(6) => self::EXTRAS,
            default => self::MAIN,
        };
        $evening = $clock->setTime(21, 0);
        $hadLunch = false;
        $pomodoros = 0;
        $spent = 0;

        while ($spent < $target && $clock < $evening->min($this->now)) {
            if (! $hadLunch && $clock->format('H:i') >= '12:10') {
                $clock = $clock->addSeconds($this->between(35 * 60, 70 * 60));
                $hadLunch = true;
            }

            $start = $clock;
            $kind = $this->between(1, 100);

            if ($kind <= 5) {
                // A meeting, written down afterwards.
                $start = $clock->ceilMinute();
                $clock = $start->addMinutes($this->pick([30, 45, 60]));
                $this->track(null, $start, $clock, [[$this->openCard($project, $start), $start, $clock]]);
                $spent += (int) $start->diffInSeconds($clock);
            } elseif ($kind <= 12) {
                $clock = $start->addSeconds($this->between(20 * 60, 70 * 60));
                $this->track(TimerKind::Stopwatch, $start, $clock, [[$this->openCard($project, $start), $start, $clock]]);
                $spent += (int) $start->diffInSeconds($clock);
            } elseif ($kind <= 19) {
                // Interrupted.
                $clock = $start->addSeconds($this->between(3 * 60, 21 * 60));
                $this->track(TimerKind::Pomodoro, $start, $clock, [[$this->openCard($project, $start), $start, $clock]]);
                $spent += (int) $start->diffInSeconds($clock);
            } else {
                $clock = $this->pomodoro($start, $project, ++$pomodoros);
                $spent += Timer::WORK_SECONDS;
            }

            $clock = $clock->addSeconds($this->between(20, 5 * 60));
        }

        return $clock;
    }

    /** A pomodoro that reaches 00:00, with its break. Some move on to another card halfway. */
    private function pomodoro(CarbonImmutable $start, TaskColor $project, int $number): CarbonImmutable
    {
        $end = $start->addSeconds(Timer::WORK_SECONDS + $this->between(0, 40));

        if ($end <= $this->now) {
            $card = $this->openCard($project, $start);
            $parts = [[$card, $start, $end]];

            if ($project === self::MAIN && $this->chance(7)) {
                $switch = $start->addSeconds($this->between(5 * 60, 20 * 60));
                $parts = [[$card, $start, $switch], [$this->openCard(self::SECOND, $switch), $switch, $end]];
            }

            $this->track(TimerKind::Pomodoro, $start, $end, $parts);
        }

        $break = $number % Timer::BREAKS_PER_CYCLE === 0 ? Timer::LONG_BREAK_SECONDS : Timer::SHORT_BREAK_SECONDS;
        $back = $end->addSeconds($this->chance(30) ? $this->between(60, $break) : $break);
        $this->track(TimerKind::Break, $end, $back, [], $break);

        return $back;
    }

    /**
     * Keep a session, unless it would end after now. Without a kind the time
     * was added by hand.
     *
     * @param  list<array{int, CarbonImmutable, CarbonImmutable}>  $parts  Card, start and end.
     */
    private function track(?TimerKind $kind, CarbonImmutable $start, CarbonImmutable $end, array $parts, int $planned = Timer::WORK_SECONDS): void
    {
        if ($end > $this->now) {
            return;
        }

        if ($kind) {
            $this->sessions[] = ['kind' => $kind, 'planned' => $kind === TimerKind::Stopwatch ? null : $planned, 'start' => $start, 'end' => $end];
        }

        foreach ($parts as [$index, $from, $to]) {
            $this->entries[] = ['card' => $index, 'session' => $kind ? count($this->sessions) - 1 : null, 'start' => $from, 'end' => $to];

            $card = $this->cards[$index];
            $card['remaining'] -= (int) $from->diffInSeconds($to);

            if ($card['remaining'] <= 0) {
                $card['completedAt'] = $to;
                $this->open = array_diff($this->open, [$index]);
            }

            $this->cards[$index] = $card;
        }
    }

    // ---- Cards

    /** The card a project is busy with. A big one lasts for days. */
    private function openCard(TaskColor $project, CarbonImmutable $at): int
    {
        if (isset($this->open[$project->value])) {
            return $this->open[$project->value];
        }

        $isRecent = $project === self::MAIN && $at > $this->now->subDays(14);
        $name = ($isRecent ? array_shift($this->awkward) : null) ?? $this->nextName($project);
        $hours = $this->pick([1.5, 3, 4, 6, 8, 12, 18]);

        return $this->open[$project->value] = $this->addCard($name, $project, $at, (int) ($hours * 3600));
    }

    private function nextName(TaskColor $project): string
    {
        if (empty($this->backlog[$project->value])) {
            [$areas, $jobs] = match ($project) {
                self::SECOND => [
                    ['Orders', 'Customers', 'Reports', 'Roles', 'Invoices', 'Imports'],
                    ['add filters', 'fix the sorting', 'bulk actions', 'CSV export', 'speed up the list', 'change history'],
                ],
                self::EXTRAS => [
                    ['Landing page', 'Newsletter', 'Product photos', 'Old site'],
                    ['small fixes', 'new texts', 'questions from the client'],
                ],
                self::LEARNING => [
                    ['Postgres', 'Vue', 'Japanese', 'Typography'],
                    ['read a chapter', 'exercises', 'small experiment', 'watch a talk'],
                ],
                default => [
                    ['Checkout', 'Search', 'Cart', 'Product page', 'Accounts', 'Stock', 'Payments', 'Emails', 'Shipping'],
                    ['write the migration', 'validation messages', 'fix the mobile layout', 'add tests', 'error handling', 'empty states', 'review feedback', 'improve the loading time', 'accessibility', 'clean up old code'],
                ],
            };

            foreach ($areas as $area) {
                foreach ($jobs as $job) {
                    $this->backlog[$project->value][] = "$area: $job";
                }
            }

            $this->backlog[$project->value] = $this->random->shuffleArray($this->backlog[$project->value]);
        }

        return (string) array_shift($this->backlog[$project->value]);
    }

    private function addCard(string $name, TaskColor $color, CarbonImmutable $at, int $seconds): int
    {
        // The notes and steps are about building software.
        $isBig = $seconds >= 6 * 3600 && in_array($color, [self::MAIN, self::SECOND], true);

        $this->cards[] = [
            'name' => $name,
            'color' => $color,
            'description' => $isBig ? "Goal: $name.\n\nAgreed with the team on ".$at->format('l').'. Details: https://example.com/issues/'.$this->between(100, 999) : null,
            'subTasks' => $isBig ? array_slice(['Look at what is there', 'Write a failing test', 'Build it', 'Check on a phone', 'Ask for a review', 'Release'], 0, $this->between(3, 6)) : [],
            'createdAt' => $at,
            'completedAt' => null,
            'remaining' => $seconds,
        ];

        return count($this->cards) - 1;
    }

    // ---- Writing it down

    /** The test user without any data. The user itself stays, so nobody is logged out. */
    private function emptyAccount(): User
    {
        $user = User::query()->where('email', self::EMAIL)->first()
            ?? User::factory()->create(['name' => 'Test User', 'email' => self::EMAIL]);

        $user->timerSessions()->delete();
        $user->tasks()->delete();
        $user->columns()->delete();
        $user->projects()->delete();
        $user->estimates()->delete();

        return $user;
    }

    /** Projects, columns and the cards that no time was spent on yet. */
    private function saveBoard(User $user): void
    {
        $user->projects()->createMany([
            ['color' => self::MAIN, 'name' => 'Harbour Store', 'is_default' => true],
            ['color' => self::SECOND, 'name' => 'Harbour Admin', 'is_default' => true],
            ['color' => self::EXTRAS, 'name' => 'Client extras'],
            ['color' => self::PLANNING, 'name' => 'Planning'],
            ['color' => self::LEARNING, 'name' => 'Learning'],
            ['color' => self::HEALTH, 'name' => 'Health'],
        ]);

        app(DefaultBoard::class)->createFor($user);

        $waiting = [
            'Templates' => [
                ['Diary', self::PLANNING, ['What went well', 'What is next', 'Check the hours']],
                ['Weekly report', self::PLANNING, ['Export the hours', 'Write the summary', 'Send it']],
                ['Release', self::MAIN, ['Update the changelog', 'Run the tests', 'Deploy', 'Watch the logs']],
            ],
            'Today' => [['Reply to the accountant', self::PLANNING, []], ['Book a dentist appointment', self::HEALTH, []]],
            'Ideas' => [
                ['Gift cards', self::MAIN, []],
                ['Dark mode for the emails', self::MAIN, []],
                ['Keyboard shortcuts', self::SECOND, []],
                ['Write about time tracking', self::LEARNING, ['Outline', 'First draft']],
                // No project has this colour.
                ['Fix the bike', TaskColor::Brown, []],
            ],
            'Monday' => [['Plan the week', self::PLANNING, []], ['Team sync', self::MAIN, []]],
            'Tuesday' => [['Swim', self::HEALTH, []]],
            'Wednesday' => [['Backup check', self::SECOND, []]],
            'Thursday' => [['Japanese lesson', self::LEARNING, ['Homework', 'Vocabulary']]],
            'Friday' => [['Weekly report', self::PLANNING, []], ['Update the dependencies', self::MAIN, []]],
        ];

        $columns = $user->columns()->get()->keyBy('name');

        foreach ($waiting as $columnName => $cards) {
            foreach ($cards as $position => [$name, $color, $subTasks]) {
                $task = $this->saveCard($user, $columns->firstOrFail(fn (Column $column) => $column->name === $columnName), [
                    // Cards in progress go above these.
                    'name' => $name, 'color' => $color, 'position' => 100 + $position,
                ]);
                $task->subTasks()->createMany(array_map(fn (string $name) => ['name' => $name], $subTasks));
            }
        }
    }

    /** @return array<int, int> Task ids by card. */
    private function saveCards(User $user): array
    {
        $today = $user->columns()->where('name', 'Today')->firstOrFail();
        $done = $user->columns()->where('name', 'Done')->firstOrFail();

        // Done has the newest day on top, and the cards of a day in order.
        $order = array_keys($this->cards);
        usort($order, fn (int $a, int $b) => [$this->completedOn($b), $a] <=> [$this->completedOn($a), $b]);

        $ids = [];
        $subTasks = [];

        foreach ($order as $position => $index) {
            $card = $this->cards[$index];
            $completedAt = $card['completedAt']?->utc();
            $createdAt = $card['createdAt']->utc();

            $task = $this->saveCard($user, $completedAt ? $done : $today, [
                'name' => $card['name'],
                'description' => $card['description'],
                'color' => $card['color'],
                'position' => $position,
                'completed_at' => $completedAt,
                'created_at' => $createdAt,
                'updated_at' => $completedAt ?? $createdAt,
            ]);
            $ids[$index] = $task->id;

            foreach ($card['subTasks'] as $number => $name) {
                $subTasks[] = ['task_id' => $task->id, 'name' => $name, 'finished' => $completedAt !== null || $number < 2, 'created_at' => $createdAt, 'updated_at' => $createdAt];
            }
        }

        $this->insert('sub_tasks', $subTasks);

        return $ids;
    }

    /** Unfinished cards sort before everything that is done. */
    private function completedOn(int $card): string
    {
        return $this->cards[$card]['completedAt']?->toDateString() ?? '9999-12-31';
    }

    /** @param  array<string, mixed>  $attributes */
    private function saveCard(User $user, Column $column, array $attributes): Task
    {
        $task = (new Task)->forceFill([...$attributes, 'user_id' => $user->id, 'column_id' => $column->id]);
        $task->save();

        return $task;
    }

    /** @param  array<int, int>  $taskIds */
    private function saveHistory(User $user, array $taskIds): void
    {
        $stamps = fn (CarbonImmutable $start, CarbonImmutable $end) => [
            'user_id' => $user->id,
            'started_at' => $start->toIso8601String(),
            'ended_at' => $end->toIso8601String(),
            'created_at' => $start->toIso8601String(),
            'updated_at' => $end->toIso8601String(),
        ];

        $this->insert('timer_sessions', array_map(fn (array $session) => [
            ...$stamps($session['start'], $session['end']),
            'kind' => $session['kind']->value,
            'planned_seconds' => $session['planned'],
        ], $this->sessions));

        // Only one session can start at a time, so the start finds its id.
        $sessionIds = DB::table('timer_sessions')->where('user_id', $user->id)
            ->selectRaw('id, extract(epoch from started_at)::bigint as start')->pluck('id', 'start');

        $this->insert('time_entries', array_map(fn (array $entry) => [
            ...$stamps($entry['start'], $entry['end']),
            'task_id' => $taskIds[$entry['card']],
            'timer_session_id' => $entry['session'] === null ? null : $sessionIds[$this->sessions[$entry['session']]['start']->getTimestamp()],
        ], $this->entries));

        $this->insert('estimates', array_map(fn (string $date, int $seconds) => [
            'user_id' => $user->id, 'date' => $date, 'seconds' => $seconds, 'created_at' => now(), 'updated_at' => now(),
        ], array_keys($this->estimates), $this->estimates));
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    // ---- Chance

    private function chance(int $percent): bool
    {
        return $this->between(1, 100) <= $percent;
    }

    private function between(int $min, int $max): int
    {
        return $this->random->getInt($min, $max);
    }

    /**
     * @template T
     *
     * @param  non-empty-list<T>  $options
     * @return T
     */
    private function pick(array $options): mixed
    {
        return $options[$this->between(0, count($options) - 1)];
    }
}
