<script setup lang="ts">
import {
    ChevronUp,
    Layers,
    Play,
    SquarePen,
    Timer as TimerIcon,
    X,
} from '@lucide/vue';
import { computed } from 'vue';
import TomatoIcon from '@/components/timer/TomatoIcon.vue';
import TomatoMark from '@/components/timer/TomatoMark.vue';
import type { TimerState } from '@/composables/useTimer';
import { useTimeLog } from '@/composables/useTimeLog';
import { formatDuration } from '@/lib/timer';
import type { Palette } from '@/types/board';

/*
 * The current card, opened: its colour, its name, the clock. The browser window
 * is often parked with only 260 x 167 px of this box on screen, so all of it
 * has to stay within 260 x 160: the clock, Start or Stop, the card, today's
 * total and the number of pomodoros. A menu would open outside that space.
 */
const props = defineProps<{
    timer: TimerState;
    palette: Palette;
    /** The card open next to the panel; null in the toolbar dropdown. */
    openTaskId: number | null;
    collapsible?: boolean;
}>();

defineEmits<{ collapse: [] }>();

const log = useTimeLog();

const tint = computed(
    () =>
        props.palette[props.timer.task?.color ?? 'white'] ??
        props.palette.white,
);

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

const pomodoros = computed(() => {
    const count = props.timer.today.pomodoros;

    return `${count} ${count === 1 ? 'pomodoro' : 'pomodoros'} done today`;
});

function addTime() {
    const id = props.openTaskId ?? props.timer.task?.id ?? null;
    const name = id === null ? undefined : props.timer.findTask(id)?.name;

    log.add(id, null, name);
}

const modeTitle = computed(() =>
    props.timer.mode === 'stopwatch'
        ? 'Switch to Pomodoro mode'
        : 'Switch to Stopwatch mode',
);

const buttonClass =
    'flex h-11 w-[88px] shrink-0 items-center justify-center gap-[7px] rounded-md text-base font-bold';
const plainClass = `${buttonClass} bg-white text-[#1f2937] shadow-[0_0_0_1px_var(--dot)] hover:bg-neutral-100`;
const textButtonClass =
    'h-[22px] shrink-0 rounded px-1 text-[11px] font-bold underline underline-offset-2 hover:bg-black/10';
const iconButtonClass =
    'flex h-6 w-[26px] items-center justify-center rounded hover:bg-black/10';
</script>

<template>
    <section
        class="timer-font relative w-[260px] shrink-0 overflow-hidden rounded-lg pl-2 text-xs/4 shadow-lg"
        :class="
            // The padding makes up for the frame, so that nothing moves.
            timer.working
                ? 'border-2 border-l-4 pt-[5px] pr-[9px] pb-2.5'
                : 'border-l-4 pt-[7px] pr-[11px] pb-3'
        "
        :style="{
            '--dot': tint.dot,
            borderColor: tint.dot,
            backgroundColor: tint.bg,
            color: tint.text,
        }"
        aria-label="Timer"
    >
        <div class="flex h-[22px] items-center gap-1">
            <p
                class="min-w-0 flex-1 truncate text-sm font-semibold"
                :title="timer.task?.name"
                data-test="timer-task"
            >
                <template v-if="timer.task">{{ timer.task.name }}</template>
                <span v-else class="font-normal">
                    Open a card to choose a task
                </span>
            </p>
            <button
                v-if="timer.task && !timer.working"
                type="button"
                class="flex size-[22px] shrink-0 items-center justify-center rounded hover:bg-black/10"
                title="Clear the task"
                aria-label="Clear the task"
                @click="timer.select(null)"
            >
                <X class="size-4" />
            </button>
            <button
                v-if="timer.active && !timer.working"
                type="button"
                :class="textButtonClass"
                @click="timer.dismiss()"
            >
                {{ timer.resting ? 'End break' : 'Close' }}
            </button>
            <button
                v-if="collapsible"
                type="button"
                class="flex size-[22px] shrink-0 items-center justify-center rounded hover:bg-black/10"
                title="Collapse"
                aria-label="Collapse the timer"
                @click="$emit('collapse')"
            >
                <ChevronUp class="size-[18px]" />
            </button>
        </div>

        <div class="mt-0.5 flex items-center justify-between">
            <p
                class="-ml-0.5 leading-[48px] font-bold whitespace-nowrap tabular-nums"
                :class="[
                    // A stopwatch past 99:59 has a sixth character.
                    timer.text.length > 5
                        ? 'text-[40px] tracking-[-1px]'
                        : 'text-[52px] tracking-[-1.5px]',
                    // Faded, to tell a break from work on any card colour.
                    { 'opacity-60': timer.resting },
                    { invisible: timer.hidden },
                ]"
                role="timer"
                data-test="timer-digits"
            >
                {{ timer.text }}
            </p>

            <button
                v-if="timer.working && timer.finished"
                type="button"
                :class="buttonClass"
                class="bg-[#37752b] text-sm text-white hover:bg-[#2b5c22]"
                @click="timer.takeBreak()"
            >
                Take break
            </button>
            <button
                v-else-if="timer.working"
                type="button"
                :class="plainClass"
                @click="timer.stop()"
            >
                <span class="size-[13px] shrink-0 rounded-[2px] bg-[#c92a18]" />
                Stop
            </button>
            <button
                v-else
                type="button"
                :class="plainClass"
                class="disabled:opacity-50"
                :disabled="startTaskId === null"
                @click="startTaskId !== null && timer.start(startTaskId)"
            >
                <Play class="size-[18px] fill-[#c92a18] text-[#c92a18]" />
                Start
            </button>
        </div>

        <button
            v-if="canSelectOpenTask"
            type="button"
            :class="textButtonClass"
            class="-ml-1 block"
            @click="timer.select(openTaskId)"
        >
            Select open task
        </button>

        <div class="mt-1.5 flex h-6 items-center gap-2 whitespace-nowrap">
            <span class="text-[11px] tracking-wider">TODAY</span>
            <b class="tabular-nums" title="Time logged today" data-test="total">
                {{ formatDuration(timer.today.seconds) }}
            </b>
            <b
                class="flex items-center gap-[3px] tabular-nums"
                :title="pomodoros"
                data-test="pomodoros"
            >
                <TomatoMark class="size-[15px]" />
                <span aria-hidden="true">{{ timer.today.pomodoros }}</span>
                <span class="sr-only">{{ pomodoros }}</span>
            </b>
            <div class="ml-auto flex">
                <button
                    type="button"
                    :class="iconButtonClass"
                    :title="modeTitle"
                    :aria-label="modeTitle"
                    @click="timer.toggleMode()"
                >
                    <TomatoIcon
                        v-if="timer.mode === 'stopwatch'"
                        class="size-4"
                    />
                    <TimerIcon v-else class="size-4" />
                </button>
                <button
                    type="button"
                    :class="iconButtonClass"
                    title="Add time"
                    aria-label="Add time"
                    @click="addTime"
                >
                    <SquarePen class="size-4" />
                </button>
                <button
                    type="button"
                    :class="iconButtonClass"
                    title="Timer log"
                    aria-label="Timer log"
                    @click="log.openLog()"
                >
                    <Layers class="size-4" />
                </button>
            </div>
        </div>

        <!-- Inside the frame, so that the frame stays whole. -->
        <div
            v-if="timer.progress > 0"
            class="absolute right-[9px] bottom-[3px] left-2 h-1 overflow-hidden rounded-full"
            :style="{ backgroundColor: `${tint.dot}55` }"
            aria-hidden="true"
        >
            <div
                class="h-full rounded-full brightness-[.55]"
                :style="{
                    backgroundColor: tint.dot,
                    width: `${timer.progress * 100}%`,
                }"
            />
        </div>
    </section>
</template>
