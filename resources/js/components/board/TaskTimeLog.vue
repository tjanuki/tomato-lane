<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ArrowLeft, Download, Plus } from '@lucide/vue';
import { computed } from 'vue';
import EntryMenu from '@/components/timer/EntryMenu.vue';
import LogLoader from '@/components/timer/LogLoader.vue';
import { getInitials } from '@/composables/useInitials';
import type { TimerState } from '@/composables/useTimer';
import { useLogEntries, useTimeLog } from '@/composables/useTimeLog';
import { formatTime, groupLog } from '@/lib/timeLog';
import { formatDuration } from '@/lib/timer';
import timeEntries from '@/routes/time-entries';
import type { Task } from '@/types/board';

/** The card's own time log, shown inside the open card. */
const props = defineProps<{
    task: Task;
    timer: TimerState;
    color: string;
}>();

defineEmits<{ back: [] }>();

const log = useTimeLog();
const { entries, today, loading } = useLogEntries(
    () => ({ task_id: props.task.id }),
    () => props.timer.today,
);
const days = computed(() => groupLog(entries.value, today.value));

const userName = computed(() => usePage().props.auth.user.name);

const marks = {
    pomodoro: { letter: 'P', title: 'Pomodoro', class: 'text-[#4f9a3f]' },
    stopwatch: { letter: 'S', title: 'Stopwatch', class: 'opacity-60' },
    manual: { letter: 'M', title: 'Added manually', class: 'opacity-60' },
};

const actionClass =
    'flex items-center gap-1.5 text-[13px] font-bold uppercase opacity-70 hover:opacity-100';
</script>

<template>
    <div class="px-[30px] pt-[30px]">
        <button
            type="button"
            class="flex max-w-[calc(100%-2rem)] items-center gap-[11px] text-[15px] leading-6"
            title="Back to the card"
            @click="$emit('back')"
        >
            <ArrowLeft class="size-[21px] shrink-0" />
            <span class="truncate opacity-75">{{ task.name }}</span>
        </button>

        <div class="mt-5 flex items-center gap-5">
            <h3 class="mr-auto text-[22px] leading-7">Time log</h3>
            <button
                type="button"
                :class="actionClass"
                @click="log.add(task.id)"
            >
                <Plus class="size-4" stroke-width="3" /> Add entry
            </button>
            <a
                :href="timeEntries.export({ query: { task_id: task.id } }).url"
                download
                :class="actionClass"
            >
                <Download class="size-4" stroke-width="2.5" /> Export
            </a>
        </div>

        <LogLoader v-if="loading" class="mt-[18px]" />
        <p v-else-if="days.length === 0" class="mt-5 text-sm opacity-75">
            No time logged on this card yet.
        </p>
        <section v-for="day in days" :key="day.date" class="mt-[18px]">
            <h4 class="flex items-baseline gap-4 leading-[26px]">
                {{ day.label }}
                <span class="text-[13px]">
                    {{ formatDuration(day.seconds) }}
                </span>
            </h4>
            <ul class="divide-y divide-black/10 text-xs">
                <template v-for="item in day.items" :key="item.key">
                    <li
                        v-for="entry in item.entries"
                        :key="entry.id"
                        class="flex h-[37px] items-center"
                        data-test="log-row"
                    >
                        <span
                            class="ml-1 flex size-[26px] shrink-0 items-center justify-center rounded-full border bg-white font-bold text-[#9b5a14]"
                            :style="{ borderColor: color }"
                        >
                            {{ getInitials(userName) }}
                        </span>
                        <span class="ml-[11px] flex-1 truncate">
                            {{ userName }}
                        </span>
                        <span class="w-12 text-right tabular-nums">
                            {{ formatDuration(entry.seconds) }}
                        </span>
                        <span class="w-[134px] text-right tabular-nums">
                            {{ formatTime(entry.from) }} -
                            {{ formatTime(entry.to) }}
                        </span>
                        <abbr
                            class="ml-1 w-3 font-bold no-underline"
                            :class="marks[entry.type].class"
                            :title="marks[entry.type].title"
                        >
                            {{ marks[entry.type].letter }}
                        </abbr>
                        <span class="flex w-[68px] justify-end">
                            <EntryMenu :entries="[entry]" />
                        </span>
                    </li>
                </template>
            </ul>
        </section>
    </div>
</template>
