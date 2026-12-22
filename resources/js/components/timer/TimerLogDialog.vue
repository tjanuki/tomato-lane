<script setup lang="ts">
import { Download, X } from '@lucide/vue';
import {
    DialogClose,
    DialogContent,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { ref } from 'vue';
import TimerLogDays from '@/components/timer/TimerLogDays.vue';
import type { TimerState } from '@/composables/useTimer';
import { useTimeLog } from '@/composables/useTimeLog';
import timeEntries from '@/routes/time-entries';
import type { Palette } from '@/types/board';
import type { LogPeriod, TimeLogFilters } from '@/types/timer';

/** Everything that was tracked, from the timer's Log button. */
defineProps<{ timer: TimerState; palette: Palette }>();

const { logOpen } = useTimeLog();

const periods: Record<LogPeriod, string> = {
    today: 'Today',
    week: 'This week',
    'two-weeks': 'This + Last week',
    month: 'This month',
    'two-months': 'This + Last month',
    all: 'All time',
};

// Kept while the board is open, like KanbanFlow's.
const period = ref<LogPeriod>('two-weeks');
const type = ref<NonNullable<TimeLogFilters['type']> | ''>('');

const filters = (): TimeLogFilters => ({
    period: period.value,
    ...(type.value && { type: type.value }),
});

const selectClass =
    'h-[30px] border border-[#ccc] bg-white px-2 text-[13px] text-[#202020]';
</script>

<template>
    <DialogRoot v-model:open="logOpen">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-black/40" />
            <!-- Closes on click, not on pointerdown: by then the card behind it
                 has ruled out that the press was meant for it. -->
            <DialogContent
                class="timer-font fixed inset-0 z-50 overflow-y-auto outline-none"
                :aria-describedby="undefined"
            >
                <div
                    class="flex min-h-full justify-center px-2 pt-[25px] pb-6"
                    @click.self="logOpen = false"
                >
                    <div
                        class="w-full max-w-[660px] self-start bg-[#f9f9f9] pb-[15px] text-[#202020] shadow-xl"
                    >
                        <header
                            class="relative flex h-8 items-center justify-center border-b border-[#ddd] bg-[#f2f2f2]"
                        >
                            <DialogTitle class="text-sm font-bold">
                                Timer log
                            </DialogTitle>
                            <DialogClose
                                class="absolute right-1 flex size-6 items-center justify-center text-[#555] hover:text-black"
                                aria-label="Close"
                            >
                                <X class="size-5" />
                            </DialogClose>
                        </header>

                        <div class="flex items-center gap-2.5 px-[15px] py-2.5">
                            <select
                                v-model="period"
                                class="w-[210px]"
                                :class="selectClass"
                                aria-label="Period"
                            >
                                <option
                                    v-for="(label, value) in periods"
                                    :key="value"
                                    :value="value"
                                >
                                    Period: {{ label }}
                                </option>
                            </select>
                            <select
                                v-model="type"
                                class="w-[180px]"
                                :class="selectClass"
                                aria-label="Entry type"
                            >
                                <option value="">Entry type: All</option>
                                <option value="pomodoro">
                                    Entry type: Pomodoro
                                </option>
                                <option value="stopwatch">
                                    Entry type: Stopwatch
                                </option>
                                <option value="manual">
                                    Entry type: Manual
                                </option>
                            </select>
                            <a
                                :href="
                                    timeEntries.export({ query: filters() }).url
                                "
                                download
                                class="ml-auto flex size-[30px] items-center justify-center text-[#555] hover:text-black"
                                title="Export as CSV"
                                aria-label="Export as CSV"
                            >
                                <Download class="size-[18px]" />
                            </a>
                        </div>

                        <TimerLogDays
                            :filters="filters()"
                            :timer="timer"
                            :palette="palette"
                        />
                    </div>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
