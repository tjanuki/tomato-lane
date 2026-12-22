<script setup lang="ts">
import {
    ChevronUp,
    Ellipsis,
    Layers,
    Play,
    SquarePen,
    Timer as TimerIcon,
    X,
} from '@lucide/vue';
import { computed } from 'vue';
import EntryMenu from '@/components/timer/EntryMenu.vue';
import TomatoIcon from '@/components/timer/TomatoIcon.vue';
import type { TimerState } from '@/composables/useTimer';
import { useTimeLog } from '@/composables/useTimeLog';
import { findTask } from '@/lib/board';
import { formatTime } from '@/lib/timeLog';
import { formatDuration } from '@/lib/timer';
import type { Column, Palette } from '@/types/board';

/*
 * A copy of KanbanFlow's panel. The top part is placed by pixel on purpose:
 * the browser window is often parked with only its top-left 172 x 127 px on
 * screen, and the countdown has to fit in there when the panel is docked.
 */
const props = defineProps<{
    timer: TimerState;
    board: Column[];
    palette: Palette;
    /** The card open next to the panel; null in the toolbar dropdown. */
    openTaskId: number | null;
    collapsible?: boolean;
}>();

defineEmits<{ collapse: [] }>();

const log = useTimeLog();

const dot = (color: string) =>
    (props.palette[color] ?? props.palette.white).dot;

// A card that is still being created cannot be timed yet.
const canSelectOpenTask = computed(
    () =>
        props.openTaskId !== null &&
        props.openTaskId > 0 &&
        props.openTaskId !== props.timer.task?.id,
);

// Start works on the chosen task or else on the open card.
const startTaskId = computed(() => {
    const id = props.timer.task?.id ?? props.openTaskId;

    return id !== null && id > 0 ? id : null;
});

const entries = computed(() =>
    props.timer.today.entries.flatMap((entry) => {
        const task = findTask(props.board, entry.taskId)?.task;

        return task ? [{ ...entry, task }] : [];
    }),
);

const label = computed(() => {
    if (props.timer.resting) {
        return 'Break time';
    }

    return props.timer.mode === 'stopwatch'
        ? 'Session time'
        : 'Time until break';
});

const footerClass =
    'flex h-[50.5px] flex-1 flex-col items-center justify-center gap-[7px] text-[10px]/3 text-[#ececec] hover:bg-[#343434]';
</script>

<template>
    <section
        class="timer-font w-[260px] shrink-0 overflow-hidden rounded bg-[#3e3e3e] text-white shadow-lg"
        aria-label="Timer"
    >
        <div class="relative h-[154px]">
            <h2 class="absolute top-[8px] left-[15px] text-lg/6 font-bold">
                {{ timer.mode === 'stopwatch' ? 'Stopwatch' : 'Pomodoro' }}
            </h2>
            <div class="absolute top-[6px] right-2 flex">
                <button
                    v-if="timer.active && !timer.working"
                    type="button"
                    class="flex size-7 items-center justify-center rounded hover:bg-white/10"
                    :title="timer.resting ? 'End the break' : 'Close the timer'"
                    :aria-label="
                        timer.resting ? 'End the break' : 'Close the timer'
                    "
                    @click="timer.dismiss()"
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
                {{ label }}
            </p>
            <p
                class="timer-digits absolute top-[59px] left-[15px]"
                :class="{
                    invisible: timer.hidden,
                    'timer-digits-long': timer.text.length > 5,
                }"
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
                :disabled="startTaskId === null"
                @click="startTaskId !== null && timer.start(startTaskId)"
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
                    <div class="flex items-center gap-[5px]">
                        <span
                            class="size-2.5 shrink-0 rounded-full"
                            :style="{ backgroundColor: dot(entry.task.color) }"
                        />
                        <span class="flex-1 truncate">
                            {{ entry.task.name }}
                        </span>
                        <!-- Not until the server knows the entry. -->
                        <span v-if="entry.id > 0" class="-my-1">
                            <EntryMenu :entries="[entry]" />
                        </span>
                    </div>
                    <p class="pl-[15px] text-white/80 italic">
                        {{ formatTime(entry.from) }} —
                        {{ entry.to ? formatTime(entry.to) : 'pending' }}
                    </p>
                </li>
            </ul>
            <button
                v-if="entries.length > 1"
                type="button"
                class="mx-auto flex h-[22px] w-10 items-center justify-center text-[#898989] hover:text-white"
                title="Show all in the timer log"
                aria-label="Show all in the timer log"
                @click="log.openLog()"
            >
                <Ellipsis class="size-[18px]" />
            </button>
            <div v-else class="h-3" />
        </div>

        <div class="mt-1 flex bg-[#2d2d2d]">
            <button
                type="button"
                :class="footerClass"
                :title="
                    timer.mode === 'stopwatch'
                        ? 'Switch to Pomodoro mode'
                        : 'Switch to Stopwatch mode'
                "
                @click="timer.toggleMode()"
            >
                <template v-if="timer.mode === 'stopwatch'">
                    <TomatoIcon class="size-[15px]" /> Pomodoro
                </template>
                <template v-else>
                    <TimerIcon class="size-[15px]" /> Stopwatch
                </template>
            </button>
            <button
                type="button"
                :class="footerClass"
                @click="log.add(openTaskId ?? timer.task?.id ?? null)"
            >
                <SquarePen class="size-[15px]" /> Add time
            </button>
            <button type="button" :class="footerClass" @click="log.openLog()">
                <Layers class="size-[15px]" /> Log
            </button>
        </div>
    </section>
</template>
