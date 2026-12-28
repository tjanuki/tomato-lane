<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import PlanMonthDialog from '@/components/reports/PlanMonthDialog.vue';
import { Button } from '@/components/ui/button';
import {
    formatDate,
    formatDifference,
    formatHours,
    monthLabel,
    shiftMonth,
    weeksOf,
} from '@/lib/reports';
import estimates from '@/routes/estimates';
import type { ReportDay } from '@/types/reports';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Estimates', href: estimates.index() }],
    },
});

/** The working hours planned for each day of a month, changed in place. */
const props = defineProps<{
    today: string;
    /** YYYY-MM */
    month: string;
    /** The full weeks that the month touches. */
    days: ReportDay[];
}>();

const planning = ref(false);

const weeks = computed(() => weeksOf(props.days));
const weekdays = computed(() =>
    props.days
        .slice(0, 7)
        .map((day) => formatDate(day.date, { weekday: 'short' })),
);

// Without the days of other months, which the weeks do include.
const total = computed(() => {
    const days = props.days.filter((day) => day.date.startsWith(props.month));

    return {
        planned: days.reduce((sum, day) => sum + (day.planned ?? 0), 0),
        spent: days.reduce((sum, day) => sum + day.spent, 0),
    };
});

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
        only: ['days'],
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
</script>

<template>
    <div class="flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
        <section class="rounded-xl border border-border bg-card p-4">
            <div class="mb-3 flex items-center gap-1">
                <h2 class="mr-auto font-medium">
                    {{ monthLabel(month) }}, in hours
                </h2>
                <Button
                    variant="outline"
                    size="sm"
                    class="mr-1"
                    @click="planning = true"
                >
                    Plan month
                </Button>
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
                            estimates.index({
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
                                {{ formatDifference(week.planned, week.spent) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="font-semibold" data-test="month-total">
                            <th
                                scope="row"
                                colspan="7"
                                class="px-2 pt-2 text-right"
                            >
                                {{ monthLabel(month) }}
                            </th>
                            <td class="px-2 pt-2 text-right tabular-nums">
                                {{ formatHours(total.planned) }}
                            </td>
                            <td class="px-2 pt-2 text-right tabular-nums">
                                {{ formatHours(total.spent) }}
                            </td>
                            <td class="px-2 pt-2 text-right tabular-nums">
                                {{
                                    formatDifference(total.planned, total.spent)
                                }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <PlanMonthDialog v-model:open="planning" :month="month" />
    </div>
</template>
