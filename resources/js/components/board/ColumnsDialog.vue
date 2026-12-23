<script setup lang="ts">
import { GripVertical, Plus, Trash2 } from '@lucide/vue';
import Sortable from 'sortablejs';
import { onBeforeUnmount, onUpdated, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type { Column } from '@/types/board';

/** Add, rename, reorder and delete columns, and set their limits. */
const props = defineProps<{ board: Column[] }>();

const emit = defineEmits<{
    add: [name: string];
    update: [columnId: number, name: string, wipLimit: number | null];
    reorder: [orderedIds: number[]];
    delete: [columnId: number];
}>();

const open = defineModel<boolean>('open', { required: true });

const list = ref<HTMLElement | null>(null);
let sortable: Sortable | undefined;

// The list exists only while the dialog is open.
watch(list, (element) => {
    sortable?.destroy();
    sortable = undefined;

    if (!element) {
        return;
    }

    let nextSibling: Node | null = null;

    sortable = Sortable.create(element, {
        handle: '[data-handle]',
        // A new column cannot move before the server knows it.
        filter: '[data-pending]',
        animation: 120,
        // The browser's own dragging does not work inside the dialog on touch.
        forceFallback: true,
        onStart: ({ item }) => {
            nextSibling = item.nextSibling;
        },
        onEnd: ({ item, oldIndex, newIndex }) => {
            if (
                oldIndex === undefined ||
                newIndex === undefined ||
                oldIndex === newIndex
            ) {
                return;
            }

            // Put the row back: Vue moves it when the new order comes in.
            element.insertBefore(item, nextSibling);
            move(oldIndex, newIndex);
        },
    });
});
onBeforeUnmount(() => sortable?.destroy());

function move(from: number, to: number) {
    const ids = props.board.map((column) => column.id);

    if (to < 0 || to >= ids.length || ids.some((id) => id < 0)) {
        return;
    }

    ids.splice(to, 0, ...ids.splice(from, 1));
    emit('reorder', ids);
}

// A row that moves in the page loses the focus; give it back, so that the
// arrow key can be pressed again.
let refocus: number | null = null;

function moveByKey(column: Column, from: number, to: number) {
    refocus = column.id;
    move(from, to);
}

onUpdated(() => {
    if (refocus !== null) {
        list.value
            ?.querySelector<HTMLElement>(`[data-handle="${refocus}"]`)
            ?.focus();
        refocus = null;
    }
});

function rename(column: Column, event: Event) {
    const input = event.target as HTMLInputElement;
    const name = input.value.trim();

    if (name === '') {
        input.value = column.name;
    } else if (name !== column.name) {
        emit('update', column.id, name, column.wipLimit);
    }
}

function setLimit(column: Column, event: Event) {
    const input = event.target as HTMLInputElement;
    const limit = input.value === '' ? null : Number(input.value);

    if (limit !== null && !(Number.isInteger(limit) && limit > 0)) {
        input.value = String(column.wipLimit ?? '');
    } else if (limit !== column.wipLimit) {
        emit('update', column.id, column.name, limit);
    }
}

const newName = ref('');

function add() {
    const name = newName.value.trim();

    if (name !== '') {
        emit('add', name);
        newName.value = '';
    }
}

function whyNotDelete(column: Column): string | null {
    if (column.kind === 'done') {
        return 'The Done column cannot be deleted';
    }

    return column.tasks.length > 0 ? 'Move or delete its cards first' : null;
}

const blur = (event: Event) => (event.target as HTMLInputElement).blur();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Columns</DialogTitle>
                <DialogDescription>
                    Drag to reorder. A limit colors the card count red when the
                    column holds more cards.
                </DialogDescription>
            </DialogHeader>

            <div
                class="-mb-2 flex gap-2 pr-11 text-xs text-muted-foreground"
                aria-hidden="true"
            >
                <span class="flex-1 pl-8">Name</span>
                <span class="w-18">Limit</span>
            </div>
            <ul ref="list" class="space-y-1">
                <li
                    v-for="(column, index) in board"
                    :key="column.id"
                    :data-pending="column.id < 0 || undefined"
                    class="flex items-center gap-2 bg-background"
                    data-test="column-row"
                >
                    <button
                        type="button"
                        :data-handle="column.id"
                        class="flex h-9 w-6 shrink-0 cursor-grab touch-none items-center justify-center rounded text-muted-foreground hover:text-foreground"
                        :aria-label="`Move ${column.name}: arrow up or down`"
                        title="Drag, or use the arrow keys"
                        @keydown.up.prevent="
                            moveByKey(column, index, index - 1)
                        "
                        @keydown.down.prevent="
                            moveByKey(column, index, index + 1)
                        "
                    >
                        <GripVertical class="size-4" />
                    </button>
                    <Input
                        :model-value="column.name"
                        maxlength="100"
                        :disabled="column.id < 0"
                        :aria-label="`Name of ${column.name}`"
                        class="min-w-0 flex-1"
                        @blur="rename(column, $event)"
                        @keydown.enter="blur"
                    />
                    <Input
                        :model-value="column.wipLimit ?? ''"
                        type="number"
                        min="1"
                        max="999"
                        placeholder="–"
                        :disabled="column.id < 0"
                        :aria-label="`Limit of ${column.name}`"
                        class="w-18 shrink-0"
                        @blur="setLimit(column, $event)"
                        @keydown.enter="blur"
                    />
                    <!-- The title is on a wrapper: a disabled button has none. -->
                    <span
                        :title="whyNotDelete(column) ?? `Delete ${column.name}`"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            :disabled="
                                column.id < 0 || whyNotDelete(column) !== null
                            "
                            :aria-label="`Delete ${column.name}`"
                            @click="emit('delete', column.id)"
                        >
                            <Trash2 />
                        </Button>
                    </span>
                </li>
            </ul>

            <form class="flex gap-2 border-t pt-4" @submit.prevent="add">
                <Input
                    v-model="newName"
                    maxlength="100"
                    placeholder="New column"
                    aria-label="Name of the new column"
                />
                <Button type="submit" :disabled="newName.trim() === ''">
                    <Plus /> Add
                </Button>
            </form>
        </DialogContent>
    </Dialog>
</template>
