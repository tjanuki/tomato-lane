<script setup lang="ts">
import { History, Timer as TimerIcon } from '@lucide/vue';
import {
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuPortal,
    DropdownMenuRoot,
    DropdownMenuTrigger,
} from 'reka-ui';
import { onBeforeUnmount, ref, watch } from 'vue';
import TomatoIcon from '@/components/timer/TomatoIcon.vue';
import type { TimerMode } from '@/types/timer';

/** The card's Timer button. Like KanbanFlow's, it opens on hover. */
defineProps<{
    buttonClass: string;
    iconClass: string;
    labelClass: string;
    /** A card that is still being created cannot be timed yet. */
    disabled: boolean;
}>();

const emit = defineEmits<{ start: [mode: TimerMode]; log: [] }>();

const open = ref(false);
let delay: ReturnType<typeof setTimeout> | undefined;

function hover(event: PointerEvent, next: boolean) {
    if (event.pointerType !== 'mouse') {
        return;
    }

    clearTimeout(delay);
    delay = setTimeout(() => (open.value = next), next ? 200 : 300);
}

// Choosing an item closes the menu; a hover still pending must not reopen it.
watch(open, () => clearTimeout(delay));

// The menu is often open already when the click arrives; keep it open.
function click(event: MouseEvent) {
    clearTimeout(delay);

    if (open.value) {
        event.preventDefault();
    }
}

onBeforeUnmount(() => clearTimeout(delay));

const itemClass =
    'flex h-[34px] cursor-pointer items-center gap-[13px] pr-[25px] pl-4 text-[15px] outline-none data-[highlighted]:bg-[#eee]';
const itemIconClass = 'size-5 text-[#7e7e7e]';
</script>

<template>
    <DropdownMenuRoot v-model:open="open" :modal="false">
        <DropdownMenuTrigger
            :class="buttonClass"
            :disabled="disabled"
            @click.capture="click"
            @pointerenter="hover($event, true)"
            @pointerleave="hover($event, false)"
        >
            <span :class="iconClass"><TimerIcon class="size-6" /></span>
            <span :class="labelClass">Timer</span>
        </DropdownMenuTrigger>
        <DropdownMenuPortal>
            <!-- Covers the label: 46px circle + 9px, 9px down. -->
            <DropdownMenuContent
                side="bottom"
                align="start"
                :side-offset="-37"
                :align-offset="55"
                :avoid-collisions="false"
                class="z-50 rounded bg-[#fdfdfd] py-[5px] text-[#202020] shadow-[0_3px_12px_rgb(0_0_0/0.3)] outline-none"
                @pointerenter="hover($event, true)"
                @pointerleave="hover($event, false)"
            >
                <DropdownMenuItem
                    :class="itemClass"
                    @select="emit('start', 'pomodoro')"
                >
                    <TomatoIcon :class="itemIconClass" /> Start Pomodoro
                </DropdownMenuItem>
                <DropdownMenuItem
                    :class="itemClass"
                    @select="emit('start', 'stopwatch')"
                >
                    <TimerIcon :class="itemIconClass" /> Start Stopwatch
                </DropdownMenuItem>
                <DropdownMenuItem :class="itemClass" @select="emit('log')">
                    <History :class="itemIconClass" /> Time log
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
