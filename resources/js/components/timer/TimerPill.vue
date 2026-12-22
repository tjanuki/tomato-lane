<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChevronDown, Play, Timer as TimerIcon } from '@lucide/vue';
import { ref, watch } from 'vue';
import TimerPanel from '@/components/timer/TimerPanel.vue';
import type { TimerState } from '@/composables/useTimer';
import type { Column, Palette } from '@/types/board';

/**
 * The toolbar's small timer, which opens into the full panel in place. It also
 * keeps the tab title, so that ticking re-renders this and not the board.
 */
const props = defineProps<{
    timer: TimerState;
    board: Column[];
    palette: Palette;
    timezone: string;
    /** While a card is open the panel is docked beside it instead. */
    cardOpen: boolean;
}>();

const expanded = ref(false);
watch(
    () => props.cardOpen,
    () => (expanded.value = false),
);
</script>

<template>
    <Head :title="timer.title" />

    <Teleport defer to="#page-actions">
        <div v-if="!cardOpen" class="relative h-[34px] min-w-[52px]">
            <TimerPanel
                v-if="expanded"
                class="absolute top-0 right-0 z-40"
                :timer="timer"
                :board="board"
                :palette="palette"
                :timezone="timezone"
                :open-task-id="null"
                collapsible
                @collapse="expanded = false"
            />
            <button
                v-else
                type="button"
                class="timer-font flex h-[34px] items-center gap-2 rounded bg-[#464646] pr-2 pl-[7px] text-xl font-bold text-white tabular-nums shadow hover:bg-[#505050]"
                title="Pomodoro timer"
                aria-label="Open the pomodoro timer"
                @click="expanded = true"
            >
                <TimerIcon v-if="!timer.active" class="size-5" />
                <template v-else>
                    <Play
                        v-if="timer.resting"
                        class="size-5 fill-[#7fdc8b] text-[#7fdc8b]"
                    />
                    <span
                        v-else
                        class="size-5 rounded-[2px]"
                        :class="
                            timer.finished ? 'bg-[#5da44f]' : 'bg-[#ed7771]'
                        "
                    />
                    <span :class="{ invisible: timer.hidden }">
                        {{ timer.text }}
                    </span>
                </template>
                <ChevronDown class="size-5 text-white/70" />
            </button>
        </div>
    </Teleport>
</template>
