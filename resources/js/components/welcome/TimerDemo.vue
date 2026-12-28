<script setup lang="ts">
import { Clock, Play } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { formatClock, WORK_SECONDS } from '@/lib/timer';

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
    'flex h-[45px] w-[105px] items-center gap-2 rounded-sm text-xl font-bold';
</script>

<template>
    <section
        aria-label="Try the timer"
        class="flex flex-col gap-4 rounded-xl bg-background p-4 text-foreground shadow-xl md:flex-row md:items-start"
    >
        <div
            class="timer-font shrink-0 rounded bg-[#3e3e3e] p-[15px] text-white md:w-[260px]"
        >
            <p class="text-lg/6 font-bold">Pomodoro</p>
            <p class="mt-3 text-xs/4 font-bold text-white/80">
                Time until break
            </p>
            <div class="flex items-center justify-between">
                <p class="timer-digits" role="timer" data-test="demo-digits">
                    {{ text }}
                </p>
                <button
                    v-if="running && finished"
                    type="button"
                    class="justify-center bg-[#3f8432] text-base/[19px] hover:bg-[#4a9a3b]"
                    :class="buttonClass"
                    @click="finish"
                >
                    Take break
                </button>
                <button
                    v-else
                    type="button"
                    class="border border-white/10 bg-[#4c4c4c] pl-2.5 hover:bg-[#565656]"
                    :class="buttonClass"
                    @click="running ? stop() : begin()"
                >
                    <template v-if="running">
                        <span
                            class="size-[22px] shrink-0 rounded-[2px] bg-[#ed7771]"
                        />
                        Stop
                    </template>
                    <template v-else>
                        <Play
                            class="size-6 shrink-0 fill-[#7fdc8b] text-[#7fdc8b]"
                        />
                        Start
                    </template>
                </button>
            </div>
            <p
                class="mt-3 flex h-[30px] items-center gap-2 rounded-sm bg-white/10 px-2 text-[13px] font-bold"
            >
                <template v-if="selected">
                    <span
                        class="size-3 shrink-0 rounded-full"
                        :style="{ backgroundColor: selected.dot }"
                    />
                    <span class="truncate">{{ selected.name }}</span>
                </template>
                <template v-else>All done. Start again?</template>
            </p>
            <p class="mt-3 text-xs text-white/75">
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
