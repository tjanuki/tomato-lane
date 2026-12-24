<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Download,
    Plus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import TaskDayDetails from '@/components/reports/TaskDayDetails.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTimeLog } from '@/composables/useTimeLog';
import { projectName } from '@/lib/board';
import type { TaskChanges } from '@/lib/board';
import { optimisticVisit } from '@/lib/optimisticVisit';
import {
    formatDate,
    formatHours,
    monthLabel,
    monthRange,
    shiftMonth,
} from '@/lib/reports';
import { groupTaskDays, sortTaskDays } from '@/lib/timeLog';
import type { TaskDaySort } from '@/lib/timeLog';
import tasks from '@/routes/tasks';
import timeEntries from '@/routes/time-entries';
import type { Palette } from '@/types/board';
import type { LogEntry, TimeLogFilters } from '@/types/timer';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tasks', href: tasks.index() }],
    },
});

/** The time spent per day and card. */
const props = defineProps<{
    /** The days shown, both included; null is open-ended. */
    from: string | null;
    to: string | null;
    today: string;
    /** Finished entries, oldest first. */
    entries: LogEntry[];
    palette: Palette;
}>();

const log = useTimeLog();

// Period
const month = computed(() =>
    (props.from ?? props.to ?? props.today).slice(0, 7),
);
const title = computed(() => {
    const range = monthRange(month.value);

    return range.from === props.from && range.to === props.to
        ? monthLabel(month.value)
        : 'Custom period';
});

const show = (range: { from: string | null; to: string | null }) =>
    router.get(tasks.index(), range, {
        only: ['from', 'to', 'entries'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });

function setDay(key: 'from' | 'to', event: Event) {
    const { value } = event.target as HTMLInputElement;

    // A date being typed is empty until it is complete.
    if (value && value !== props[key]) {
        show({ from: props.from, to: props.to, [key]: value });
    }
}

// Projects: everything, those of the weekly report, or a single colour.
const project = ref('all');
const projects = computed(() => {
    const used = new Set(props.entries.map((entry) => entry.color));

    return Object.entries(props.palette).filter(
        ([color, tint]) =>
            tint.project !== null || used.has(color) || project.value === color,
    );
});

const shown = computed(() =>
    props.entries.filter(
        ({ color }) =>
            project.value === 'all' ||
            (project.value === 'default'
                ? props.palette[color].isDefault
                : color === project.value),
    ),
);

// Rows
const sort = ref<TaskDaySort>({ by: 'date', descending: true });
const rows = computed(() =>
    sortTaskDays(groupTaskDays(shown.value), sort.value),
);
const total = computed(() =>
    shown.value.reduce((sum, entry) => sum + entry.seconds, 0),
);

function sortBy(by: TaskDaySort['by']) {
    sort.value = {
        by,
        descending: sort.value.by === by ? !sort.value.descending : true,
    };
}

const ariaSort = (by: TaskDaySort['by']) =>
    sort.value.by !== by
        ? 'none'
        : sort.value.descending
          ? 'descending'
          : 'ascending';

const opened = ref<string | null>(null);

const updateCard = (taskId: number, changes: TaskChanges) =>
    optimisticVisit<{ entries: LogEntry[] }>(
        tasks.update(taskId),
        changes,
        ['entries'],
        ({ entries }) => ({
            entries: entries.map((entry) =>
                entry.taskId === taskId
                    ? {
                          ...entry,
                          taskName: changes.name ?? entry.taskName,
                          color: changes.color ?? entry.color,
                      }
                    : entry,
            ),
        }),
    );

// Export
const exportUrl = (filters: TimeLogFilters) =>
    timeEntries.export({
        query: {
            ...(props.from && { from: props.from }),
            ...(props.to && { to: props.to }),
            ...filters,
        },
    }).url;
const shownFilters = computed<TimeLogFilters>(() =>
    project.value === 'all'
        ? {}
        : project.value === 'default'
          ? { projects: 'default' }
          : { color: project.value },
);

const fieldClass =
    'h-9 rounded-md border border-input bg-background px-3 text-sm dark:scheme-dark';
</script>

<template>
    <div class="flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center gap-2">
            <Button
                variant="ghost"
                size="icon"
                title="Previous month"
                aria-label="Previous month"
                @click="show(monthRange(shiftMonth(month, -1)))"
            >
                <ChevronLeft />
            </Button>
            <h2 class="min-w-36 text-center font-medium">{{ title }}</h2>
            <Button
                variant="ghost"
                size="icon"
                title="Next month"
                aria-label="Next month"
                @click="show(monthRange(shiftMonth(month, 1)))"
            >
                <ChevronRight />
            </Button>
            <div class="flex items-center gap-2 text-sm text-muted-foreground">
                <input
                    type="date"
                    aria-label="From"
                    :value="from"
                    :max="to ?? undefined"
                    :class="fieldClass"
                    @change="setDay('from', $event)"
                />
                to
                <input
                    type="date"
                    aria-label="To"
                    :value="to"
                    :min="from ?? undefined"
                    :class="fieldClass"
                    @change="setDay('to', $event)"
                />
            </div>
            <select v-model="project" aria-label="Projects" :class="fieldClass">
                <option value="all">All projects</option>
                <option value="default">Default projects</option>
                <option v-for="[color] in projects" :key="color" :value="color">
                    {{ projectName(palette, color) }}
                </option>
            </select>

            <div class="ml-auto flex gap-2">
                <DropdownMenu :modal="false">
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline">
                            <Download /> CSV <ChevronDown />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem as-child>
                            <a
                                :href="exportUrl({ projects: 'default' })"
                                download
                            >
                                Default projects, for the weekly report
                            </a>
                        </DropdownMenuItem>
                        <DropdownMenuItem as-child>
                            <a :href="exportUrl(shownFilters)" download>
                                The rows shown here
                            </a>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <Button @click="log.add()"><Plus /> Add time</Button>
            </div>
        </div>

        <section class="rounded-xl border border-border bg-card p-4">
            <p v-if="rows.length === 0" class="text-sm text-muted-foreground">
                No time in this period.
            </p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-muted-foreground">
                        <th
                            scope="col"
                            class="w-28 pb-2 font-normal sm:w-36"
                            :aria-sort="ariaSort('date')"
                        >
                            <button
                                type="button"
                                class="flex items-center gap-1 hover:text-foreground"
                                @click="sortBy('date')"
                            >
                                Date
                                <component
                                    :is="sort.descending ? ArrowDown : ArrowUp"
                                    v-if="sort.by === 'date'"
                                    class="size-3"
                                />
                            </button>
                        </th>
                        <th scope="col" class="pb-2 font-normal sm:w-44">
                            <span class="sr-only sm:not-sr-only">Project</span>
                        </th>
                        <th scope="col" class="pb-2 font-normal">Name</th>
                        <th
                            scope="col"
                            class="w-16 pb-2 font-normal sm:w-28"
                            :aria-sort="ariaSort('seconds')"
                        >
                            <button
                                type="button"
                                class="ml-auto flex items-center gap-1 hover:text-foreground"
                                @click="sortBy('seconds')"
                            >
                                <component
                                    :is="sort.descending ? ArrowDown : ArrowUp"
                                    v-if="sort.by === 'seconds'"
                                    class="size-3"
                                />
                                Hours
                            </button>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="row in rows" :key="row.key">
                        <tr
                            class="cursor-pointer border-t border-border hover:bg-muted/50"
                            data-test="task-day"
                            @click="
                                opened = opened === row.key ? null : row.key
                            "
                        >
                            <td class="py-2 whitespace-nowrap tabular-nums">
                                {{
                                    formatDate(row.date, {
                                        weekday: 'short',
                                        month: 'short',
                                        day: 'numeric',
                                    })
                                }}<span class="hidden sm:inline"
                                    >, {{ row.date.slice(0, 4) }}</span
                                >
                            </td>
                            <td class="py-2 pr-3">
                                <span class="flex items-center gap-2">
                                    <span
                                        class="size-2.5 shrink-0 rounded-full"
                                        :style="{
                                            backgroundColor:
                                                palette[row.color].dot,
                                        }"
                                    />
                                    <span class="hidden truncate sm:inline">
                                        {{ projectName(palette, row.color) }}
                                    </span>
                                </span>
                            </td>
                            <td class="py-2 pr-3">
                                <button
                                    type="button"
                                    class="text-left wrap-anywhere"
                                    :aria-expanded="opened === row.key"
                                >
                                    {{ row.name }}
                                </button>
                            </td>
                            <td class="py-2 text-right tabular-nums">
                                {{ formatHours(row.seconds, 2) }}
                            </td>
                        </tr>
                        <tr v-if="opened === row.key">
                            <td colspan="4" class="pb-3">
                                <TaskDayDetails
                                    :row="row"
                                    :palette="palette"
                                    @update="
                                        (changes) =>
                                            updateCard(row.taskId, changes)
                                    "
                                />
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tfoot>
                    <tr class="border-t border-border font-semibold">
                        <th scope="row" colspan="3" class="pt-2 text-left">
                            Total
                        </th>
                        <td
                            class="pt-2 text-right tabular-nums"
                            data-test="total"
                        >
                            {{ formatHours(total, 2) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </section>
    </div>
</template>
