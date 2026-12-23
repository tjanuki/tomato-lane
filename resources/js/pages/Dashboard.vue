<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import ColumnChart from '@/components/reports/ColumnChart.vue';
import { Button } from '@/components/ui/button';
import {
    formatDate,
    formatHours,
    monthLabel,
    shiftMonth,
    weeksOf,
} from '@/lib/reports';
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
    /** The month of the plan, YYYY-MM. */
    month: string;
    hasDefaultProjects: boolean;
    periods: ReportPeriod[];
    week: ReportDay[];
    days: ReportDay[];
    months: ReportMonth[];
}>();

const periodNames = {
    today: 'today',
    week: 'this week',
    month: 'this month',
};

const weekColumns = computed(() =>
    props.week.map((day) => ({
        key: day.date,
        label: formatDate(day.date, { weekday: 'short' }),
        tip: formatDate(day.date, {
            weekday: 'long',
            month: 'long',
            day: 'numeric',
        }),
        values: [(day.planned ?? 0) / 3600, day.spent / 3600],
    })),
);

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

// Plan
const weeks = computed(() => weeksOf(props.days));
const weekdays = computed(() =>
    props.days
        .slice(0, 7)
        .map((day) => formatDate(day.date, { weekday: 'short' })),
);

function plan(day: ReportDay, event: Event) {
    const input = event.target as HTMLInputElement;
    const old = day.planned === null ? '' : String(day.planned / 3600);

    if (input.value === old && input.validity.valid) {
        return;
    }

    if (!input.validity.valid) {
        input.value = old;
        toast.error('Enter hours from 0 to 24 in steps of 0.5.');

        return;
    }

    router.visit(estimates.update(), {
        data: {
            date: day.date,
            hours: input.value === '' ? null : Number(input.value),
        },
        only: ['periods', 'week', 'days', 'months'],
        preserveScroll: true,
        preserveState: true,
        showProgress: false,
        onError: (errors) => {
            input.value = old;
            toast.error(Object.values(errors)[0]);
        },
        onNetworkError: () => {
            input.value = old;
            toast.error('Could not reach the server.');
        },
    });
}

const difference = (planned: number, spent: number) => {
    const hours = formatHours(spent - planned);

    return Number(hours) > 0 ? `+${hours}` : hours;
};

const cardClass = 'rounded-xl border border-border bg-card p-4';
const segmentClass =
    'rounded-md px-2.5 py-1 text-sm text-muted-foreground aria-pressed:bg-muted aria-pressed:text-foreground';
</script>

<template>
    <Head title="Dashboard" />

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
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section :class="cardClass">
                <h2 class="mb-3 font-medium">This week, in hours</h2>
                <ColumnChart
                    :columns="weekColumns"
                    :series="[
                        { name: 'Planned', color: 'var(--viz-plan)' },
                        { name: 'Spent', color: 'var(--viz-actual)' },
                    ]"
                    label="Planned and spent hours this week"
                    :format="(hours) => `${hours.toFixed(1)}h`"
                />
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
        </div>

        <section :class="cardClass">
            <div class="mb-3 flex items-center gap-1">
                <h2 class="mr-auto font-medium">
                    Plan for {{ monthLabel(month) }}
                </h2>
                <Button
                    v-for="[by, label, icon] in [
                        [-1, 'Previous month', ChevronLeft],
                        [1, 'Next month', ChevronRight],
                    ] as const"
                    :key="by"
                    variant="ghost"
                    size="icon"
                    as-child
                >
                    <Link
                        :href="
                            dashboard({
                                query: { month: shiftMonth(month, by) },
                            })
                        "
                        :only="['month', 'days']"
                        preserve-scroll
                        preserve-state
                        :aria-label="label"
                        :title="label"
                    >
                        <component :is="icon" />
                    </Link>
                </Button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead>
                        <tr class="text-left text-xs text-muted-foreground">
                            <th
                                v-for="weekday in weekdays"
                                :key="weekday"
                                scope="col"
                                class="px-1 pb-1 font-normal"
                            >
                                {{ weekday }}
                            </th>
                            <th
                                v-for="name in ['Planned', 'Spent', 'Diff']"
                                :key="name"
                                scope="col"
                                class="px-2 pb-1 text-right font-normal"
                            >
                                {{ name }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="week in weeks" :key="week.days[0].date">
                            <td
                                v-for="day in week.days"
                                :key="day.date"
                                class="p-1"
                            >
                                <div
                                    class="rounded-md border border-border p-1.5"
                                    :class="{
                                        'opacity-55':
                                            !day.date.startsWith(month),
                                        'border-primary': day.date === today,
                                    }"
                                >
                                    <div
                                        class="flex items-center justify-between gap-1"
                                    >
                                        <span
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ Number(day.date.slice(8)) }}
                                        </span>
                                        <input
                                            :key="day.planned ?? 'none'"
                                            type="number"
                                            min="0"
                                            max="24"
                                            step="0.5"
                                            placeholder="–"
                                            :value="
                                                day.planned === null
                                                    ? ''
                                                    : day.planned / 3600
                                            "
                                            :aria-label="`Planned hours on ${day.date}`"
                                            class="h-7 w-12 [appearance:textfield] rounded bg-transparent px-1 text-right font-medium outline-none hover:bg-muted focus:bg-muted focus:ring-2 focus:ring-ring/50 [&::-webkit-inner-spin-button]:appearance-none"
                                            @blur="plan(day, $event)"
                                            @keydown.enter="
                                                (
                                                    $event.target as HTMLInputElement
                                                ).blur()
                                            "
                                        />
                                    </div>
                                    <p
                                        class="h-4 text-right text-xs text-muted-foreground tabular-nums"
                                    >
                                        <template v-if="day.spent > 0">
                                            {{ formatHours(day.spent) }} spent
                                        </template>
                                    </p>
                                </div>
                            </td>
                            <td class="px-2 text-right tabular-nums">
                                {{ formatHours(week.planned) }}
                            </td>
                            <td class="px-2 text-right tabular-nums">
                                {{ formatHours(week.spent) }}
                            </td>
                            <td class="px-2 text-right tabular-nums">
                                {{ difference(week.planned, week.spent) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="months.length > 0" :class="cardClass">
            <h2 class="mb-2 font-medium">Months, in hours</h2>
            <div class="max-h-96 overflow-y-auto">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-card">
                        <tr class="text-xs text-muted-foreground">
                            <th scope="col" class="py-1 text-left font-normal">
                                Month
                            </th>
                            <th
                                v-for="name in ['Planned', 'Spent', 'Diff']"
                                :key="name"
                                scope="col"
                                class="py-1 text-right font-normal"
                            >
                                {{ name }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in months"
                            :key="row.month"
                            class="border-t border-border"
                        >
                            <th
                                scope="row"
                                class="py-1.5 text-left font-normal"
                            >
                                {{ monthLabel(row.month) }}
                            </th>
                            <td class="text-right tabular-nums">
                                {{ formatHours(row.planned) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ formatHours(row.spent) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ difference(row.planned, row.spent) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
