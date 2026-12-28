<script setup lang="ts">
import { Clock, Play } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import TomatoMark from '@/components/timer/TomatoMark.vue';
import { formatClock, formatDuration, WORK_SECONDS } from '@/lib/timer';

/**
 * A board to try without an account. It looks like the real one, but the clock
 * runs a pomodoro in DEMO_SECONDS and nothing is saved.
 */
const DEMO_SECONDS = 12;

type Card = {
    id: number;
    name: string;
    project: string;
    bg: string;
    dot: string;
    minutes: number;
};

const work = { project: 'Work', bg: '#bfe3fb', dot: '#3b9fd6' };
const learning = { project: 'Learning', bg: '#ddd6fe', dot: '#8b5cf6' };
const home = { project: 'Home', bg: '#bbe8c8', dot: '#22c55e' };
const NO_CARD = { bg: '#e5e7eb', dot: '#9ca3af' };

const ideas: Card[] = [
    { id: 1, name: 'Plan the spring trip', ...home, minutes: 0 },
    { id: 2, name: 'Try a new sourdough', ...home, minutes: 0 },
];
const start = {
    today: [
        { id: 3, name: 'Draft the proposal', ...work, minutes: 50 },
        { id: 4, name: 'Read chapter four', ...learning, minutes: 0 },
        { id: 5, name: 'Send the invoice', ...work, minutes: 0 },
    ],
    done: [{ id: 6, name: 'Reply to Sam', ...work, minutes: 25 }],
};

const today = ref<Card[]>([...start.today]);
const done = ref<Card[]>([...start.done]);
const selectedId = ref<number | null>(3);
const selected = computed(
    () => today.value.find((card) => card.id === selectedId.value) ?? null,
);

/** Like the real timer, white when there is no card. */
const tint = computed(() => selected.value ?? NO_CARD);
/** Every card's time is in whole pomodoros of 25 minutes. */
const minutes = computed(() =>
    [...today.value, ...done.value].reduce(
        (sum, card) => sum + card.minutes,
        0,
    ),
);

const elapsed = ref(0);
const running = ref(false);
const finished = computed(() => elapsed.value >= WORK_SECONDS);
const text = computed(() => formatClock(WORK_SECONDS - elapsed.value));
let ticker: ReturnType<typeof setInterval> | undefined;

function begin() {
    if (!selected.value) {
        // Everything is done: start over.
        today.value = [...start.today];
        done.value = [...start.done];
        selectedId.value = 3;
    }

    const startedAt = performance.now();
    elapsed.value = 0;
    running.value = true;
    clearInterval(ticker);
    ticker = setInterval(() => {
        const part = (performance.now() - startedAt) / 1000 / DEMO_SECONDS;
        elapsed.value = Math.min(WORK_SECONDS, Math.floor(part * WORK_SECONDS));

        if (finished.value) {
            clearInterval(ticker);
        }
    }, 80);
}

function stop() {
    clearInterval(ticker);
    running.value = false;
    elapsed.value = 0;
}

function finish() {
    const card = selected.value;
    stop();

    if (card) {
        today.value = today.value.filter(({ id }) => id !== card.id);
        done.value = [{ ...card, minutes: card.minutes + 25 }, ...done.value];
        selectedId.value = today.value[0]?.id ?? null;
    }
}

onBeforeUnmount(() => clearInterval(ticker));

const lanes = computed(() => [
    { name: 'Ideas', cards: ideas },
    { name: 'Today', cards: today.value },
    { name: 'Done', cards: done.value },
]);

const isTimed = (card: Card) => running.value && card.id === selectedId.value;
const buttonClass =
    'flex h-11 w-[88px] shrink-0 items-center justify-center gap-[7px] rounded-md font-bold';
</script>

<template>
    <section
        aria-label="Try the timer"
        class="flex flex-col gap-4 rounded-xl bg-background p-4 text-foreground shadow-xl md:flex-row md:items-start"
    >
        <div class="shrink-0 md:w-[260px]">
            <!-- The look of TimerPanel, without the buttons a demo has no use for. -->
            <div
                class="timer-font relative rounded-lg pl-2 text-xs/4 text-[#1f2937] shadow-lg"
                :class="
                    running
                        ? 'border-2 border-l-4 pt-[5px] pr-[9px] pb-2.5'
                        : 'border-l-4 pt-[7px] pr-[11px] pb-3'
                "
                :style="{
                    '--dot': tint.dot,
                    borderColor: tint.dot,
                    backgroundColor: tint.bg,
                }"
            >
                <p class="truncate text-sm/[22px] font-semibold">
                    {{ selected?.name ?? 'All done. Start again?' }}
                </p>
                <div class="mt-0.5 flex items-center justify-between">
                    <p
                        class="-ml-0.5 text-[52px] leading-[48px] font-bold tracking-[-1.5px] whitespace-nowrap tabular-nums"
                        role="timer"
                        data-test="demo-digits"
                    >
                        {{ text }}
                    </p>
                    <button
                        v-if="running && finished"
                        type="button"
                        class="bg-[#37752b] text-sm text-white hover:bg-[#2b5c22]"
                        :class="buttonClass"
                        @click="finish"
                    >
                        Take break
                    </button>
                    <button
                        v-else
                        type="button"
                        class="bg-white text-base shadow-[0_0_0_1px_var(--dot)] hover:bg-neutral-100"
                        :class="buttonClass"
                        @click="running ? stop() : begin()"
                    >
                        <template v-if="running">
                            <span
                                class="size-[13px] shrink-0 rounded-[2px] bg-[#c92a18]"
                            />
                            Stop
                        </template>
                        <template v-else>
                            <Play
                                class="size-[18px] fill-[#c92a18] text-[#c92a18]"
                            />
                            Start
                        </template>
                    </button>
                </div>
                <p class="mt-1.5 flex h-6 items-center gap-2">
                    <span class="text-[11px] tracking-wider">TODAY</span>
                    <b class="tabular-nums">
                        {{ formatDuration(minutes * 60) }}
                    </b>
                    <b class="flex items-center gap-[3px] tabular-nums">
                        <TomatoMark class="size-[15px]" />
                        {{ minutes / 25 }}
                        <span class="sr-only">pomodoros</span>
                    </b>
                </p>
                <div
                    v-if="elapsed > 0"
                    class="absolute right-[9px] bottom-[3px] left-2 h-1 overflow-hidden rounded-full"
                    :style="{ backgroundColor: `${tint.dot}55` }"
                    aria-hidden="true"
                >
                    <div
                        class="h-full rounded-full brightness-[.55]"
                        :style="{
                            backgroundColor: tint.dot,
                            width: `${(elapsed / WORK_SECONDS) * 100}%`,
                        }"
                    />
                </div>
            </div>
            <p class="mt-3 text-xs text-muted-foreground">
                In this demo, 25 minutes take {{ DEMO_SECONDS }} seconds.
            </p>
        </div>

        <div class="grid min-w-0 flex-1 grid-cols-2 gap-3 sm:grid-cols-3">
            <div
                v-for="lane in lanes"
                :key="lane.name"
                class="min-w-0 rounded-xl bg-muted/60 p-2"
                :class="{ 'max-sm:hidden': lane.name === 'Ideas' }"
            >
                <h2 class="py-1.5 text-center text-sm font-semibold">
                    {{ lane.name }}
                    <span class="font-normal text-muted-foreground">
                        {{ lane.cards.length }}
                    </span>
                </h2>
                <TransitionGroup
                    tag="ul"
                    class="min-h-52 space-y-1.5"
                    enter-active-class="motion-safe:transition motion-safe:duration-300"
                    enter-from-class="motion-safe:-translate-x-6 opacity-0"
                >
                    <li v-for="card in lane.cards" :key="card.id">
                        <!-- Only cards of Today can be timed here. -->
                        <component
                            :is="lane.name === 'Today' ? 'button' : 'div'"
                            :type="lane.name === 'Today' ? 'button' : undefined"
                            :disabled="
                                lane.name === 'Today' ? running : undefined
                            "
                            :aria-pressed="
                                lane.name === 'Today'
                                    ? card.id === selectedId
                                    : undefined
                            "
                            class="block w-full rounded-md pl-3 text-left text-[13px] text-[#1f2937] shadow-sm"
                            :class="
                                isTimed(card)
                                    ? 'border-2 border-l-4 py-2 pr-2.5'
                                    : 'border-l-4 py-2.5 pr-3'
                            "
                            :style="{
                                backgroundColor: card.bg,
                                borderColor: card.dot,
                            }"
                            @click="
                                lane.name === 'Today' && (selectedId = card.id)
                            "
                        >
                            <span class="block leading-snug font-semibold">
                                {{ card.name }}
                            </span>
                            <span
                                class="mt-1.5 flex h-4 items-center gap-1 text-[11px]"
                            >
                                <template
                                    v-if="card.minutes > 0 || isTimed(card)"
                                >
                                    <Clock class="size-3.5" />
                                    <template v-if="card.minutes > 0">
                                        {{ card.minutes }}m
                                    </template>
                                    <b
                                        v-if="isTimed(card)"
                                        class="text-red-800"
                                    >
                                        + {{ Math.floor(elapsed / 60) }}m
                                    </b>
                                </template>
                                <span class="ml-auto truncate max-sm:hidden">
                                    {{ card.project }}
                                </span>
                            </span>
                        </component>
                    </li>
                </TransitionGroup>
            </div>
        </div>
    </section>
</template>
