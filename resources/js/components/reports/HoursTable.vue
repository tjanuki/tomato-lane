<script setup lang="ts">
import { formatDifference, formatHours } from '@/lib/reports';

export type HoursRow = {
    key: string;
    label: string;
    /** Seconds; null when nothing was planned. */
    planned: number | null;
    spent: number;
    /** The row that today is in. */
    current?: boolean;
};

/** Planned and spent hours, one row for each period. */
defineProps<{
    /** What the rows are: Day, Week or Month. */
    heading: string;
    rows: HoursRow[];
}>();
</script>

<template>
    <table class="w-full text-sm">
        <thead class="sticky top-0 bg-card">
            <tr class="text-xs text-muted-foreground">
                <th scope="col" class="py-1 text-left font-normal">
                    {{ heading }}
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
                v-for="row in rows"
                :key="row.key"
                class="border-t border-border"
                :class="{ 'font-semibold': row.current }"
                :aria-current="row.current ? 'date' : undefined"
            >
                <th
                    scope="row"
                    class="py-1.5 text-left"
                    :class="{ 'font-normal': !row.current }"
                >
                    {{ row.label }}
                </th>
                <td class="text-right tabular-nums">
                    {{ row.planned === null ? '–' : formatHours(row.planned) }}
                </td>
                <td class="text-right tabular-nums">
                    {{ formatHours(row.spent) }}
                </td>
                <td class="text-right tabular-nums">
                    {{ formatDifference(row.planned ?? 0, row.spent) }}
                </td>
            </tr>
        </tbody>
    </table>
</template>
