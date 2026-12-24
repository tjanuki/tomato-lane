<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChevronDown, Play, Timer as TimerIcon } from '@lucide/vue';
import { ref, watch } from 'vue';
import TimerPanel from '@/components/timer/TimerPanel.vue';
import type { TimerState } from '@/composables/useTimer';
import type { Palette } from '@/types/board';

/**
 * The small timer in the header, which opens into the full panel in place. It
 * also keeps the tab title, so that ticking re-renders this and not the page.
 */
const props = defineProps<{
    timer: TimerState;
    palette: Palette;
    /** The page's own part of the tab title. */
    title: string;
}>();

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
            class="timer-font flex h-[34px] items-center gap-2 rounded bg-[#464646] pr-2 pl-[7px] text-xl font-bold text-white tabular-nums shadow hover:bg-[#505050]"
            title="Timer"
            aria-label="Open the timer"
            @click="expanded = true"
        >
            <TimerIcon v-if="!timer.active" class="size-5" />
            <template v-else>
                <Play
                    v-if="!timer.working"
                    class="size-5 fill-[#7fdc8b] text-[#7fdc8b]"
                />
                <span
                    v-else
                    class="size-5 rounded-[2px]"
                    :class="timer.finished ? 'bg-[#5da44f]' : 'bg-[#ed7771]'"
                />
                <span :class="{ invisible: timer.hidden }">
                    {{ timer.text }}
                </span>
            </template>
            <ChevronDown class="size-5 text-white/70" />
        </button>
    </div>
</template>
