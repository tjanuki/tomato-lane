<script setup lang="ts">
import { computed } from 'vue';
import EntryMenu from '@/components/timer/EntryMenu.vue';
import LogLoader from '@/components/timer/LogLoader.vue';
import type { TimerState } from '@/composables/useTimer';
import { useLogEntries, useTimeLog } from '@/composables/useTimeLog';
import { formatTime, groupLog } from '@/lib/timeLog';
import type { LogItem } from '@/lib/timeLog';
import { formatDuration } from '@/lib/timer';
import type { Palette } from '@/types/board';
import type { TimeLogFilters } from '@/types/timer';

/** The days of the timer log. Mounted, and so loaded, only while it is open. */
const props = defineProps<{
    filters: TimeLogFilters;
    timer: TimerState;
    palette: Palette;
}>();

const log = useTimeLog();
const { entries, today, loading } = useLogEntries(
    () => props.filters,
    () => props.timer.today,
);
const days = computed(() => groupLog(entries.value, today.value));

const dot = (color: string) =>
    (props.palette[color] ?? props.palette.white).dot;

function status(item: LogItem): string {
    switch (item.type) {
        case 'manual':
            return 'Manually added time';
        case 'stopwatch':
            return 'Stopwatch';
        case 'pomodoro':
            return item.completed ? 'Successful Pomodoro' : 'Stopped Pomodoro';
    }
}
</script>

<template>
    <LogLoader v-if="loading" class="my-6" />
    <p v-else-if="days.length === 0" class="px-[15px] py-6 text-sm">
        No time entries in this period.
    </p>
    <div v-else class="space-y-2.5 px-[15px]">
        <section
            v-for="day in days"
            :key="day.date"
            class="rounded-[5px] border border-[#ccc] bg-white"
            data-test="log-day"
        >
            <h3
                class="flex h-[51px] items-center gap-5 border-b border-[#ccc] px-2.5 text-[13px] text-[#666]"
            >
                <span class="mr-2.5 text-xl text-[#202020]">
                    {{ day.label }}
                </span>
                {{ formatDuration(day.seconds) }}
                <span>
                    {{ day.pomodoros }}
                    {{ day.pomodoros === 1 ? 'Pomodoro' : 'Pomodoros' }}
                </span>
            </h3>
            <ul class="px-2.5 text-xs">
                <li
                    v-for="item in day.items"
                    :key="item.key"
                    class="flex border-b border-dashed border-[#ccc] py-[7px]"
                >
                    <div class="min-w-0 flex-1">
                        <div
                            v-for="entry in item.entries"
                            :key="entry.id"
                            class="flex items-center gap-[5px] leading-[18px] font-bold not-first:mt-1.5"
                        >
                            <span
                                class="size-2.5 shrink-0 rounded-full"
                                :style="{ backgroundColor: dot(entry.color) }"
                            />
                            <span class="truncate">{{ entry.taskName }}</span>
                        </div>
                        <p
                            class="pl-[15px] text-[11px] leading-[18px] italic"
                            :class="
                                item.completed
                                    ? 'text-[#2f7d1e]'
                                    : 'text-[#666]'
                            "
                        >
                            {{ status(item) }}
                        </p>
                    </div>
                    <span
                        class="shrink-0 pl-3 leading-[18px] text-[#666] tabular-nums"
                    >
                        {{ formatTime(item.from) }} - {{ formatTime(item.to) }}
                    </span>
                    <span
                        class="w-[52px] shrink-0 text-right leading-[18px] text-[#666] tabular-nums"
                    >
                        {{ formatDuration(item.seconds) }}
                    </span>
                    <span class="-mt-[3px] ml-3 shrink-0">
                        <EntryMenu :entries="item.entries" />
                    </span>
                </li>
            </ul>
            <div class="p-2.5">
                <button
                    type="button"
                    class="h-[25px] rounded-[3px] bg-[#3f7fc9] px-[13px] text-[11px] font-bold text-white shadow-sm hover:bg-[#3672b8]"
                    @click="log.add(null, day.date)"
                >
                    Add time entry
                </button>
            </div>
        </section>
    </div>
</template>
