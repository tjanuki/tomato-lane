<script setup lang="ts">
import { ChevronUp, Play, X } from '@lucide/vue';
import { computed } from 'vue';
import type { TimerState } from '@/composables/useTimer';
import { findTask } from '@/lib/board';
import { formatDuration } from '@/lib/timer';
import type { Column, Palette } from '@/types/board';
import type { TimeEntry } from '@/types/timer';

/*
 * A copy of KanbanFlow's panel. The top part is placed by pixel on purpose:
 * the browser window is often parked with only its top-left 172 x 127 px on
 * screen, and the countdown has to fit in there when the panel is docked.
 */
const props = defineProps<{
    timer: TimerState;
    board: Column[];
    palette: Palette;
    timezone: string;
    /** The card open next to the panel; null in the toolbar dropdown. */
    openTaskId: number | null;
    collapsible?: boolean;
}>();

defineEmits<{ collapse: [] }>();

const dot = (color: string) =>
    (props.palette[color] ?? props.palette.white).dot;

// A card that is still being created cannot be timed yet.
const canSelectOpenTask = computed(
    () =>
        props.openTaskId !== null &&
        props.openTaskId > 0 &&
        props.openTaskId !== props.timer.task?.id,
);

const entries = computed(() =>
    props.timer.today.entries.flatMap((entry) => {
        const task = findTask(props.board, entry.taskId)?.task;

        return task ? [{ ...entry, task }] : [];
    }),
);

const time = (iso: string) =>
    new Intl.DateTimeFormat('en-US', {
        timeZone: props.timezone,
        hour: 'numeric',
        minute: '2-digit',
    }).format(new Date(iso));

const range = (entry: TimeEntry) =>
    `${time(entry.startedAt)} — ${entry.endedAt ? time(entry.endedAt) : 'pending'}`;
</script>

<template>
    <section
        class="timer-font w-[260px] shrink-0 overflow-hidden rounded bg-[#3e3e3e] pb-3 text-white shadow-lg"
        aria-label="Pomodoro timer"
    >
        <div class="relative h-[154px]">
            <h2 class="absolute top-[8px] left-[15px] text-lg/6 font-bold">
                Pomodoro
            </h2>
            <div class="absolute top-[6px] right-2 flex">
                <button
                    v-if="timer.resting"
                    type="button"
                    class="flex size-7 items-center justify-center rounded hover:bg-white/10"
                    title="End the break"
                    aria-label="End the break"
                    @click="timer.endBreak()"
                >
                    <X class="size-5" />
                </button>
                <button
                    v-if="collapsible"
                    type="button"
                    class="flex size-7 items-center justify-center rounded hover:bg-white/10"
                    title="Collapse"
                    aria-label="Collapse the timer"
                    @click="$emit('collapse')"
                >
                    <ChevronUp class="size-5" />
                </button>
            </div>

            <p
                class="absolute top-[43px] left-[15px] text-xs/4 font-bold text-white/80"
            >
                {{ timer.resting ? 'Break time' : 'Time until break' }}
            </p>
            <p
                class="timer-digits absolute top-[59px] left-[15px]"
                :class="{ invisible: timer.hidden }"
                role="timer"
                data-test="timer-digits"
            >
                {{ timer.text }}
            </p>

            <button
                v-if="timer.working && timer.finished"
                type="button"
                class="absolute top-[60px] left-[140px] h-[45px] w-[105px] rounded-sm bg-[#5da44f] text-base/[19px] font-bold tracking-wide hover:bg-[#66b257]"
                @click="timer.takeBreak()"
            >
                Take<br />break
            </button>
            <button
                v-else-if="timer.working"
                type="button"
                class="absolute top-[60px] left-[140px] flex h-[45px] w-[105px] items-center gap-2 rounded-sm border border-white/10 bg-[#4c4c4c] pl-[11px] text-xl font-bold hover:bg-[#565656]"
                @click="timer.stop()"
            >
                <span class="size-[25px] shrink-0 rounded-[2px] bg-[#ed7771]" />
                Stop
            </button>
            <button
                v-else
                type="button"
                class="absolute top-[60px] left-[140px] flex h-[45px] w-[105px] items-center gap-1.5 rounded-sm border border-white/10 bg-[#4c4c4c] pl-[9px] text-xl font-bold hover:bg-[#565656] disabled:opacity-50"
                :disabled="!timer.task || timer.task.id < 0"
                @click="timer.task && timer.start(timer.task.id)"
            >
                <Play class="size-6 shrink-0 fill-[#7fdc8b] text-[#7fdc8b]" />
                Start
            </button>

            <div
                class="absolute top-[124px] left-[15px] flex h-[30px] w-[230px] items-center gap-1 rounded-sm bg-[#505050] px-1.5 text-xs font-bold"
            >
                <template v-if="timer.task">
                    <span
                        class="size-3 shrink-0 rounded-full"
                        :style="{ backgroundColor: dot(timer.task.color) }"
                    />
                    <span class="min-w-0 flex-1 truncate">
                        {{ timer.task.name }}
                    </span>
                    <button
                        v-if="!timer.working"
                        type="button"
                        class="flex size-5 shrink-0 items-center justify-center rounded hover:bg-white/10"
                        title="Clear the task"
                        aria-label="Clear the task"
                        @click="timer.select(null)"
                    >
                        <X class="size-4" />
                    </button>
                </template>
                <span v-else class="font-normal text-white/70">
                    Open a card to choose a task
                </span>
            </div>
        </div>

        <button
            v-if="canSelectOpenTask"
            type="button"
            class="mx-auto mt-[5px] -mb-[5px] block text-sm/[23px] text-white/80 underline hover:text-white"
            @click="timer.select(openTaskId)"
        >
            Select open task
        </button>

        <div class="mt-[31px] px-[15px] text-xs">
            <p class="flex items-baseline gap-3 pl-[3px]">
                <b class="mr-2 text-sm/[18px]">TODAY</b>
                <span>{{ formatDuration(timer.today.seconds) }}</span>
                <span>
                    {{ timer.today.pomodoros }}
                    {{ timer.today.pomodoros === 1 ? 'Pomodoro' : 'Pomodoros' }}
                </span>
            </p>
            <ul class="mt-1 space-y-1">
                <li
                    v-for="entry in entries"
                    :key="entry.id"
                    class="h-[44px] rounded-sm bg-[#4b4b4b] px-[5px] pt-1 leading-[18px]"
                >
                    <p class="flex items-center gap-[5px]">
                        <span
                            class="size-2.5 shrink-0 rounded-full"
                            :style="{ backgroundColor: dot(entry.task.color) }"
                        />
                        <span class="truncate">{{ entry.task.name }}</span>
                    </p>
                    <p class="pl-[15px] text-white/80 italic">
                        {{ range(entry) }}
                    </p>
                </li>
            </ul>
        </div>
    </section>
</template>
