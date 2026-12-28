<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChevronDown, Play, Timer as TimerIcon } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import TimerPanel from '@/components/timer/TimerPanel.vue';
import type { TimerState } from '@/composables/useTimer';
import type { Palette } from '@/types/board';

/**
 * The small timer in the header, which opens into the full panel in place and
 * looks like it: the colour of the card, framed while it is worked on. It also
 * keeps the tab title, so that ticking re-renders this and not the page.
 */
const props = defineProps<{
    timer: TimerState;
    palette: Palette;
    /** The page's own part of the tab title. */
    title: string;
}>();

const tint = computed(
    () =>
        props.palette[props.timer.task?.color ?? 'white'] ??
        props.palette.white,
);

const expanded = ref(false);
watch(
    () => props.timer.cardOpen,
    () => (expanded.value = false),
);
</script>

<template>
    <Head :title="timer.titlePrefix + title" />

    <!-- While a card is open the panel is docked beside it instead. -->
    <div v-if="!timer.cardOpen" class="relative h-[34px] min-w-[52px]">
        <TimerPanel
            v-if="expanded"
            class="absolute top-0 right-0 z-40"
            :timer="timer"
            :palette="palette"
            :open-task-id="null"
            collapsible
            @collapse="expanded = false"
        />
        <button
            v-else
            type="button"
            class="timer-font relative flex h-[34px] items-center gap-2 rounded-md pl-1.5 text-xl font-bold tabular-nums shadow hover:brightness-95"
            :class="[
                // The padding makes up for the frame, so that the width stays.
                timer.working
                    ? 'border-2 border-l-4 pr-1.5'
                    : 'border-l-4 pr-2',
                // Room for the progress bar.
                { 'pb-1': timer.progress > 0 },
            ]"
            :style="{
                borderColor: tint.dot,
                backgroundColor: tint.bg,
                color: tint.text,
            }"
            title="Timer"
            aria-label="Open the timer"
            @click="expanded = true"
        >
            <TimerIcon v-if="!timer.active" class="size-5" />
            <template v-else>
                <Play
                    v-if="!timer.working"
                    class="size-5 fill-[#37752b] text-[#37752b]"
                />
                <span
                    v-else
                    class="mx-[3.5px] size-[13px] rounded-[2px]"
                    :class="timer.finished ? 'bg-[#37752b]' : 'bg-[#c92a18]'"
                />
                <span
                    :class="{
                        invisible: timer.hidden,
                        'opacity-60': timer.resting,
                    }"
                >
                    {{ timer.text }}
                </span>
            </template>
            <ChevronDown class="size-5 opacity-60" />
            <span
                v-if="timer.progress > 0"
                class="absolute inset-x-1.5 bottom-0.5 h-[3px] overflow-hidden rounded-full"
                :style="{ backgroundColor: `${tint.dot}55` }"
                aria-hidden="true"
            >
                <span
                    class="block h-full rounded-full brightness-[.55]"
                    :style="{
                        backgroundColor: tint.dot,
                        width: `${timer.progress * 100}%`,
                    }"
                />
            </span>
        </button>
    </div>
</template>
