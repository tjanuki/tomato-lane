<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { refDebounced } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDate, monthLabel } from '@/lib/reports';
import planRoutes from '@/routes/estimates/plan';
import type { PlannedDay } from '@/types/reports';

/**
 * Plan a whole month, like app:initialize-estimation. The server does the
 * sums, also for the preview, so that what is shown is what will be saved.
 */
const props = defineProps<{
    /** YYYY-MM */
    month: string;
}>();

const open = defineModel<boolean>('open', { required: true });

const weekdays = {
    mon: 'Mon',
    tue: 'Tue',
    wed: 'Wed',
    thu: 'Thu',
    fri: 'Fri',
    sat: 'Sat',
    sun: 'Sun',
};

/** A number input gives a number, or '' when it is empty. */
type Hours = Record<string, number | string>;

const days = ref<Hours>({});
const weekly = ref<Hours>({});
const replace = ref(false);
const weeks = ref<PlannedDay[][]>([]);
const error = ref('');
const loading = ref(false);
const saving = ref(false);
let request: AbortController | undefined;

const filled = (hours: Hours) =>
    Object.fromEntries(
        Object.entries(hours).filter(([, value]) => value !== ''),
    );

const input = computed(() => ({
    month: props.month,
    days: filled(days.value),
    weekly: filled(weekly.value),
    replace: replace.value,
}));
const settled = refDebounced(input, 200);

async function preview() {
    request?.abort();
    const current = (request = new AbortController());

    try {
        const response = await fetch(
            planRoutes.show({ query: input.value }).url,
            { headers: { Accept: 'application/json' }, signal: current.signal },
        );
        const body = await response.json();

        if (response.status === 422) {
            error.value = body.message;
        } else if (response.ok) {
            weeks.value = body as PlannedDay[][];
            error.value = '';
        } else {
            throw new Error(String(response.status));
        }

        loading.value = false;
    } catch {
        if (!current.signal.aborted) {
            loading.value = false;
            error.value = 'Could not load the preview.';
        }
    }
}

watch(open, () => {
    request?.abort();

    if (open.value) {
        days.value = {};
        weekly.value = {};
        replace.value = false;
        weeks.value = [];
        error.value = '';
        loading.value = true;
        void preview();
    }
});

// The button waits for the preview of what was typed last.
watch(input, () => (loading.value = true));
watch(settled, () => {
    if (open.value) {
        void preview();
    }
});

const changed = computed(() =>
    weeks.value.flat().filter((day) => day.planned !== day.before),
);
const replaced = computed(
    () => changed.value.filter((day) => day.before !== null).length,
);
const hasKept = computed(() => weeks.value.flat().some(isKept));

const plural = (count: number) => `${count} ${count === 1 ? 'day' : 'days'}`;
const total = (week: PlannedDay[]) =>
    week.reduce((sum, day) => sum + (day.planned ?? 0), 0) / 3600;

function isKept(day: PlannedDay): boolean {
    return day.before !== null && day.planned === day.before;
}

function missesMax(week: PlannedDay[], index: number): boolean {
    const max = weekly.value[index] ?? '';

    return !loading.value && max !== '' && Number(max) !== total(week);
}

function save() {
    if (loading.value || saving.value || error.value || !changed.value.length) {
        return;
    }

    const count = changed.value.length;

    router.visit(planRoutes.store(), {
        data: input.value,
        only: ['days'],
        preserveScroll: true,
        preserveState: true,
        onStart: () => (saving.value = true),
        onFinish: () => (saving.value = false),
        onSuccess: () => {
            open.value = false;
            toast.success(`${plural(count)} planned.`);
        },
        onError: (errors) => {
            error.value = Object.values(errors)[0];
        },
        onNetworkError: () => {
            toast.error('Could not reach the server.');
        },
    });
}

const inputClass =
    'h-8 w-14 [appearance:textfield] rounded-md border border-input bg-transparent px-1.5 text-right outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-inner-spin-button]:appearance-none';
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>Plan {{ monthLabel(month) }}</DialogTitle>
                <DialogDescription>
                    In a week with a max, the days without fixed hours share
                    what is left, and Saturday gets the remainder.
                </DialogDescription>
            </DialogHeader>

            <form class="contents" @submit.prevent="save">
                <div class="overflow-x-auto p-1">
                    <table class="w-full min-w-[640px] text-sm tabular-nums">
                        <thead>
                            <tr class="text-xs text-muted-foreground">
                                <td />
                                <th scope="col" class="px-1 pb-1 font-normal">
                                    Max
                                </th>
                                <th
                                    v-for="(label, day) in weekdays"
                                    :key="day"
                                    scope="col"
                                    class="px-1 pb-1 text-right font-normal"
                                >
                                    {{ label }}
                                </th>
                                <th
                                    scope="col"
                                    class="px-1 pb-1 text-right font-normal"
                                >
                                    Total
                                </th>
                            </tr>
                            <tr class="border-b">
                                <th
                                    scope="row"
                                    colspan="2"
                                    class="pr-1 pb-2 text-left font-normal whitespace-nowrap"
                                >
                                    Fixed hours
                                </th>
                                <td
                                    v-for="(label, day) in weekdays"
                                    :key="day"
                                    class="px-1 pb-2 text-right"
                                >
                                    <input
                                        v-model="days[day]"
                                        type="number"
                                        min="0"
                                        max="24"
                                        step="0.5"
                                        placeholder="–"
                                        :aria-label="`Fixed hours on ${label}`"
                                        :class="inputClass"
                                    />
                                </td>
                                <td />
                            </tr>
                        </thead>
                        <tbody :aria-busy="loading">
                            <tr
                                v-for="(week, index) in weeks"
                                :key="week[0].date"
                                data-test="plan-week"
                            >
                                <th
                                    scope="row"
                                    class="pr-1 text-left font-normal whitespace-nowrap"
                                >
                                    {{
                                        formatDate(week[0].date, {
                                            month: 'short',
                                            day: 'numeric',
                                        })
                                    }}
                                </th>
                                <td class="px-1 py-1 text-center">
                                    <input
                                        v-model="weekly[index]"
                                        type="number"
                                        min="0"
                                        max="168"
                                        step="0.5"
                                        placeholder="–"
                                        :aria-label="`Max hours in the week of ${week[0].date}`"
                                        :class="inputClass"
                                    />
                                </td>
                                <td
                                    v-for="day in week"
                                    :key="day.date"
                                    class="px-2.5 text-right"
                                    :class="{
                                        'text-muted-foreground':
                                            isKept(day) || day.planned === null,
                                        'font-semibold text-amber-700 dark:text-amber-400':
                                            day.before !== null && !isKept(day),
                                    }"
                                    :title="
                                        day.before !== null && !isKept(day)
                                            ? `Was ${day.before / 3600}`
                                            : undefined
                                    "
                                >
                                    <span class="relative">
                                        {{
                                            day.planned === null
                                                ? '–'
                                                : day.planned / 3600
                                        }}
                                        <span
                                            v-if="isKept(day)"
                                            class="absolute left-full"
                                            >*</span
                                        >
                                    </span>
                                </td>
                                <td
                                    class="px-1 text-right font-medium"
                                    :class="{
                                        'text-destructive': missesMax(
                                            week,
                                            index,
                                        ),
                                    }"
                                    :title="
                                        missesMax(week, index)
                                            ? 'Not the same as the max'
                                            : undefined
                                    "
                                >
                                    {{ total(week) }}
                                    <span
                                        v-if="missesMax(week, index)"
                                        class="sr-only"
                                    >
                                        (not the same as the max)
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="space-y-2 text-sm">
                    <p v-if="hasKept" class="text-xs text-muted-foreground">
                        * Already planned, stays as it is
                    </p>
                    <label class="flex w-fit items-center gap-2">
                        <input
                            v-model="replace"
                            type="checkbox"
                            class="size-4 accent-primary"
                        />
                        Replace days that are already planned
                    </label>
                    <p
                        v-if="replaced > 0"
                        class="text-amber-700 dark:text-amber-400"
                    >
                        {{ plural(replaced) }} that
                        {{ replaced === 1 ? 'was' : 'were' }} already planned
                        will change.
                    </p>
                    <p v-if="error" role="alert" class="text-destructive">
                        {{ error }}
                    </p>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        :disabled="
                            loading ||
                            saving ||
                            error !== '' ||
                            changed.length === 0
                        "
                    >
                        {{
                            changed.length === 0
                                ? 'Nothing to plan'
                                : `Plan ${plural(changed.length)}`
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
