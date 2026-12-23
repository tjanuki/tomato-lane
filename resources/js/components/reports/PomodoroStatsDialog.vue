<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ColumnChart from '@/components/reports/ColumnChart.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { bucketDays, bucketsCsv } from '@/lib/reports';
import { pomodoroStats } from '@/routes';
import type { PomodoroDays, StatsGroup, StatsPeriod } from '@/types/reports';

/** Finished pomodoros over time. */
const open = defineModel<boolean>('open', { required: true });

const periods: Record<StatsPeriod, string> = {
    '7-days': 'Last 7 days',
    '30-days': 'Last 30 days',
    '90-days': 'Last 90 days',
    'this-month': 'This month',
    'this-year': 'This year',
};
const groups: Record<StatsGroup, string> = {
    day: 'Day',
    week: 'Week',
    month: 'Month',
};

const period = ref<StatsPeriod>('30-days');
const group = ref<StatsGroup>('day');
const data = ref<PomodoroDays | null>(null);
const loading = ref(false);
let request: AbortController | undefined;

async function load() {
    request?.abort();
    const current = (request = new AbortController());
    loading.value = true;

    try {
        const response = await fetch(
            pomodoroStats({ query: { period: period.value } }).url,
            { headers: { Accept: 'application/json' }, signal: current.signal },
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        data.value = (await response.json()) as PomodoroDays;
        loading.value = false;
    } catch {
        if (!current.signal.aborted) {
            loading.value = false;
            toast.error('Could not load the statistics.');
        }
    }
}

watch([open, period], () => {
    if (open.value) {
        void load();
    } else {
        request?.abort();
    }
});

const buckets = computed(() =>
    data.value ? bucketDays(data.value, group.value) : [],
);
const total = computed(() =>
    buckets.value.reduce((sum, bucket) => sum + bucket.count, 0),
);

function download() {
    const url = URL.createObjectURL(
        new Blob([bucketsCsv(buckets.value)], { type: 'text/csv' }),
    );
    const link = document.createElement('a');
    link.href = url;
    link.download = `pomodoro-statistics-${data.value?.to}.csv`;
    link.click();
    URL.revokeObjectURL(url);
}

const selectClass =
    'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>Pomodoro statistics</DialogTitle>
                <DialogDescription>
                    Pomodoros that reached 00:00.
                </DialogDescription>
            </DialogHeader>

            <div class="flex flex-wrap items-center gap-2">
                <select
                    v-model="period"
                    :class="selectClass"
                    aria-label="Period"
                >
                    <option
                        v-for="(label, value) in periods"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </option>
                </select>
                <select
                    v-model="group"
                    :class="selectClass"
                    aria-label="Group by"
                >
                    <option
                        v-for="(label, value) in groups"
                        :key="value"
                        :value="value"
                    >
                        By {{ label.toLowerCase() }}
                    </option>
                </select>
                <span class="ml-auto text-sm text-muted-foreground">
                    {{ total }} in total
                </span>
                <Button
                    variant="outline"
                    :disabled="buckets.length === 0"
                    @click="download"
                >
                    Export CSV
                </Button>
            </div>

            <!-- Room for the tooltip above the chart. -->
            <div
                class="min-h-64 min-w-0 pt-10 transition-opacity"
                :class="{ 'opacity-50': loading }"
            >
                <ColumnChart
                    v-if="data"
                    :key="`${data.from}-${group}`"
                    :columns="
                        buckets.map(({ count, ...bucket }) => ({
                            ...bucket,
                            values: [count],
                        }))
                    "
                    :series="[
                        { name: 'Pomodoros', color: 'var(--viz-actual)' },
                    ]"
                    label="Finished pomodoros"
                    :format="String"
                />
            </div>
        </DialogContent>
    </Dialog>
</template>
