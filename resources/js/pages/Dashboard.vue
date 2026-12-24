<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChartColumn } from '@lucide/vue';
import { computed, ref } from 'vue';
import ColumnChart from '@/components/reports/ColumnChart.vue';
import HoursTable from '@/components/reports/HoursTable.vue';
import PomodoroStatsDialog from '@/components/reports/PomodoroStatsDialog.vue';
import { Button } from '@/components/ui/button';
import { formatDate, formatHours, monthLabel, weeksOf } from '@/lib/reports';
import { board, dashboard } from '@/routes';
import estimates from '@/routes/estimates';
import type { ReportDay, ReportMonth, ReportPeriod } from '@/types/reports';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const props = defineProps<{
    today: string;
    hasDefaultProjects: boolean;
    periods: ReportPeriod[];
    week: ReportDay[];
    /** The full weeks that this month touches. */
    days: ReportDay[];
    months: ReportMonth[];
}>();

const periodNames = {
    today: 'today',
    week: 'this week',
    month: 'this month',
};

const hours = (row: { planned: number | null; spent: number }) => [
    (row.planned ?? 0) / 3600,
    row.spent / 3600,
];

const dayColumns = computed(() =>
    props.week.map((day) => ({
        key: day.date,
        label: formatDate(day.date, { weekday: 'short' }),
        tip: formatDate(day.date, {
            weekday: 'long',
            month: 'long',
            day: 'numeric',
        }),
        values: hours(day),
    })),
);
const dayRows = computed(() =>
    props.week.map((day) => ({
        ...day,
        key: day.date,
        label: formatDate(day.date, {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
        }),
        current: day.date === props.today,
    })),
);

const weeks = computed(() =>
    weeksOf(props.days).map((week) => {
        const [from, to] = [week.days[0].date, week.days[6].date];
        const short = (date: string) =>
            formatDate(date, { month: 'short', day: 'numeric' });

        return {
            key: from,
            label: `${short(from)} – ${short(to)}`,
            start: short(from),
            planned: week.planned,
            spent: week.spent,
            current: from <= props.today && props.today <= to,
        };
    }),
);
const weekColumns = computed(() =>
    weeks.value.map((week) => ({
        key: week.key,
        label: week.start,
        tip: week.label,
        values: hours(week),
    })),
);

const monthRows = computed(() =>
    props.months.map((row) => ({
        ...row,
        key: row.month,
        label: monthLabel(row.month),
        current: props.today.startsWith(row.month),
    })),
);

/** How the time on default projects is divided, for the bar in each tile. */
const ratio = (period: ReportPeriod) =>
    period.projects
        .filter((project) => project.isDefault && project.seconds > 0)
        .map((project) => ({
            ...project,
            percent: (project.seconds / period.spent) * 100,
        }));

const showingStats = ref(false);

// Project split
const splitKey = ref<ReportPeriod['key']>('month');
const defaultOnly = ref(props.hasDefaultProjects);
const split = computed(() => {
    const projects = props.periods
        .find((period) => period.key === splitKey.value)!
        .projects.filter((project) => project.isDefault || !defaultOnly.value);
    const total = projects.reduce((sum, project) => sum + project.seconds, 0);

    return projects.map((project) => ({
        ...project,
        percent: total > 0 ? (project.seconds / total) * 100 : 0,
    }));
});

const series = [
    { name: 'Planned', color: 'var(--viz-plan)' },
    { name: 'Spent', color: 'var(--viz-actual)' },
];

const cardClass = 'rounded-xl border border-border bg-card p-4';
const segmentClass =
    'rounded-md px-2.5 py-1 text-sm text-muted-foreground aria-pressed:bg-muted aria-pressed:text-foreground';
</script>

<template>
    <Teleport defer to="#page-actions">
        <Button
            variant="ghost"
            size="icon"
            class="size-8 text-muted-foreground"
            title="Pomodoro statistics"
            aria-label="Pomodoro statistics"
            @click="showingStats = true"
        >
            <ChartColumn />
        </Button>
    </Teleport>
    <PomodoroStatsDialog v-model:open="showingStats" />

    <div class="flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
        <p
            v-if="!hasDefaultProjects"
            class="rounded-xl border border-amber-500/50 bg-amber-500/10 p-4 text-sm"
        >
            No time counts here yet. Mark the projects you plan hours for as
            default, with “Edit projects” on the
            <Link :href="board()" class="underline underline-offset-2">
                board</Link
            >.
        </p>

        <section class="grid gap-4 sm:grid-cols-3" aria-label="Time left">
            <div
                v-for="period in periods"
                :key="period.key"
                :class="cardClass"
                :data-test="`left-${period.key}`"
            >
                <h2 class="text-sm text-muted-foreground">
                    {{
                        period.spent > period.planned
                            ? 'Over plan'
                            : 'Time left'
                    }}
                    {{ periodNames[period.key] }}
                </h2>
                <p class="mt-1 text-3xl font-semibold">
                    {{ formatHours(Math.abs(period.planned - period.spent))
                    }}<span class="ml-0.5 text-lg font-normal">h</span>
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ formatHours(period.spent) }} of
                    {{ formatHours(period.planned) }} planned hours
                </p>
                <template v-if="ratio(period).length > 0">
                    <div
                        class="mt-3 flex h-1.5 gap-0.5 overflow-hidden rounded"
                        aria-hidden="true"
                    >
                        <div
                            v-for="project in ratio(period)"
                            :key="project.color"
                            :style="{
                                width: `${project.percent}%`,
                                backgroundColor: project.color,
                            }"
                        />
                    </div>
                    <p class="mt-1.5 flex flex-wrap gap-x-3 text-xs">
                        <span
                            v-for="project in ratio(period)"
                            :key="project.color"
                        >
                            {{ project.name }}
                            {{ Math.round(project.percent) }}%
                        </span>
                    </p>
                </template>
            </div>
        </section>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <section :class="cardClass">
                <h2 class="mb-3 font-medium">This week, in hours</h2>
                <ColumnChart
                    :columns="dayColumns"
                    :series="series"
                    label="Planned and spent hours this week"
                    :format="(hours) => `${hours.toFixed(1)}h`"
                />
            </section>
            <section :class="cardClass">
                <h2 class="mb-2 font-medium">This week by day</h2>
                <HoursTable heading="Day" :rows="dayRows" />
            </section>

            <section :class="cardClass">
                <h2 class="mb-3 font-medium">This month, in hours</h2>
                <ColumnChart
                    :columns="weekColumns"
                    :series="series"
                    label="Planned and spent hours in the weeks of this month"
                    :format="(hours) => `${hours.toFixed(1)}h`"
                />
            </section>
            <section :class="cardClass">
                <h2 class="mb-2 font-medium">This month by week</h2>
                <HoursTable heading="Week" :rows="weeks" />
            </section>

            <section :class="cardClass">
                <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1">
                    <h2 class="font-medium">Projects</h2>
                    <div class="flex" role="group" aria-label="Period">
                        <button
                            v-for="period in periods"
                            :key="period.key"
                            type="button"
                            class="capitalize"
                            :class="segmentClass"
                            :aria-pressed="splitKey === period.key"
                            @click="splitKey = period.key"
                        >
                            {{ period.key }}
                        </button>
                    </div>
                    <label class="ml-auto flex items-center gap-1.5 text-sm">
                        <input
                            v-model="defaultOnly"
                            type="checkbox"
                            class="size-4 accent-primary"
                        />
                        Default only
                    </label>
                </div>
                <p
                    v-if="split.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No time in this period.
                </p>
                <ul v-else class="space-y-3">
                    <li
                        v-for="project in split"
                        :key="project.name + project.color"
                        class="text-sm"
                        data-test="split-row"
                    >
                        <div class="flex items-baseline gap-3">
                            <span class="min-w-0 flex-1 truncate">
                                {{ project.name }}
                            </span>
                            <span class="text-muted-foreground tabular-nums">
                                {{ formatHours(project.seconds) }}h
                            </span>
                            <span class="w-10 text-right tabular-nums">
                                {{ Math.round(project.percent) }}%
                            </span>
                        </div>
                        <!-- The card colour says which project it is. -->
                        <div class="mt-1 h-2 rounded-r bg-muted">
                            <div
                                class="h-full rounded-r"
                                :style="{
                                    width: `${project.percent}%`,
                                    backgroundColor: project.color,
                                }"
                            />
                        </div>
                    </li>
                </ul>
            </section>

            <section v-if="months.length > 0" :class="cardClass">
                <h2 class="mb-2 font-medium">All months</h2>
                <div class="max-h-96 overflow-y-auto">
                    <HoursTable heading="Month" :rows="monthRows" />
                </div>
            </section>
        </div>
    </div>
</template>
