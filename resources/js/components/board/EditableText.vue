<script setup lang="ts">
import { nextTick, ref } from 'vue';

/**
 * Text that turns into a field when it is clicked. Leaving the field saves;
 * Escape gives up. Enter saves too, or with multiline ⌘/Ctrl + Enter.
 */
const props = defineProps<{
    value: string;
    label: string;
    placeholder?: string;
    maxlength: number;
    multiline?: boolean;
    /** Keep the old text when the field is left empty. */
    required?: boolean;
}>();

const emit = defineEmits<{ save: [value: string] }>();

const editing = ref(false);
const draft = ref('');
const field = ref<HTMLTextAreaElement | null>(null);
const display = ref<HTMLButtonElement | null>(null);

async function start() {
    draft.value = props.value;
    editing.value = true;
    await nextTick();
    field.value?.focus();
    field.value?.setSelectionRange(draft.value.length, draft.value.length);
}

function save() {
    // Removing the field after Escape or Enter blurs it once more.
    if (!editing.value) {
        return;
    }

    editing.value = false;
    const value = draft.value.trim();

    if (value !== props.value && (value !== '' || !props.required)) {
        emit('save', value);
    }
}

async function leave(keep: boolean) {
    if (keep) {
        save();
    }

    editing.value = false;
    await nextTick();
    display.value?.focus();
}

function onEnter(event: KeyboardEvent) {
    // Enter that confirms Japanese input does not end the edit.
    if (event.isComposing) {
        return;
    }

    if (!props.multiline || event.metaKey || event.ctrlKey) {
        event.preventDefault();
        void leave(true);
    }
}

function onEscape(event: KeyboardEvent) {
    // Only this field closes, not the card around it.
    event.stopPropagation();

    if (!event.isComposing) {
        void leave(false);
    }
}
</script>

<template>
    <textarea
        v-if="editing"
        ref="field"
        v-model="draft"
        rows="1"
        :maxlength="maxlength"
        :aria-label="label"
        :placeholder="placeholder"
        class="-mx-1.5 -my-0.5 block field-sizing-content w-[calc(100%+12px)] resize-none rounded bg-white/70 px-1.5 py-0.5 text-neutral-800 ring-1 ring-black/25 outline-none focus:ring-2"
        :class="{ 'min-h-20': multiline }"
        @blur="save"
        @keydown.enter="onEnter"
        @keydown.esc="onEscape"
    />
    <button
        v-else
        ref="display"
        type="button"
        :title="`Edit the ${label.toLowerCase()}`"
        class="-mx-1.5 -my-0.5 block w-[calc(100%+12px)] cursor-text rounded px-1.5 py-0.5 text-left wrap-anywhere whitespace-pre-wrap hover:bg-black/5"
        @click="start"
    >
        <template v-if="value">{{ value }}</template>
        <span v-else class="opacity-60">{{ placeholder }}</span>
    </button>
</template>
