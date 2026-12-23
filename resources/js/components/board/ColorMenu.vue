<script setup lang="ts">
import { Check, SquarePen } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Palette } from '@/types/board';

defineOptions({ inheritAttrs: false });

/** Pick one of the card colours, listed under their project names. */
const props = defineProps<{
    palette: Palette;
    selected: string;
    label: string;
    /** Colours that cannot be picked. */
    taken?: string[];
    /** Offer to edit the projects themselves. */
    editable?: boolean;
}>();

const emit = defineEmits<{
    pick: [color: string];
    edit: [];
    /** Prevent the event to keep the focus from going back to the button. */
    closed: [event: Event];
}>();

const open = defineModel<boolean>('open', { default: false });

const named = (project: string | null, color: string) =>
    project !== null && project.toLowerCase() !== color;

// Named colours first; they are the ones in use.
const colors = computed(() =>
    Object.entries(props.palette).sort(
        ([, a], [, b]) =>
            Number(b.project !== null) - Number(a.project !== null),
    ),
);
</script>

<template>
    <DropdownMenu v-model:open="open" :modal="false">
        <!-- Pressing the button leaves the focus where it is, so that a card
             name being typed next to it is not given up. -->
        <DropdownMenuTrigger as-child @mousedown.prevent>
            <button
                type="button"
                v-bind="$attrs"
                :aria-label="label"
                :title="label"
            >
                <slot />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            align="start"
            class="max-h-80 overflow-y-auto"
            @close-auto-focus="(event: Event) => emit('closed', event)"
        >
            <DropdownMenuItem
                v-for="[color, tint] in colors"
                :key="color"
                :disabled="taken?.includes(color)"
                @select="emit('pick', color)"
            >
                <span
                    class="size-4 rounded-full"
                    :style="{ backgroundColor: tint.dot }"
                />
                <span class="flex-1">
                    <template v-if="named(tint.project, color)">
                        {{ tint.project }}
                    </template>
                    <span v-else class="capitalize">{{ color }}</span>
                </span>
                <Check v-if="color === selected" aria-label="Selected" />
            </DropdownMenuItem>
            <template v-if="editable">
                <DropdownMenuSeparator />
                <DropdownMenuItem @select="emit('edit')">
                    <SquarePen /> Edit projects…
                </DropdownMenuItem>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
