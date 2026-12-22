<script setup lang="ts">
import { computed, onBeforeUnmount, onBeforeUpdate, onMounted, ref } from 'vue';
import BoardColumn from '@/components/board/BoardColumn.vue';
import type { TaskCommand } from '@/components/board/TaskCard.vue';
import TaskDialog from '@/components/board/TaskDialog.vue';
import TimeLogDialogs from '@/components/timer/TimeLogDialogs.vue';
import TimerPill from '@/components/timer/TimerPill.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useBoardActions } from '@/composables/useBoardActions';
import { useOpenCard } from '@/composables/useOpenCard';
import { settleDrop } from '@/composables/useTaskSortable';
import { provideTimeLog } from '@/composables/useTimeLog';
import { useTimer } from '@/composables/useTimer';
import { findTask } from '@/lib/board';
import { board as boardRoute } from '@/routes';
import type { BoardPageProps, Task } from '@/types/board';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Board', href: boardRoute() }],
    },
});

const props = defineProps<BoardPageProps>();
const actions = useBoardActions();
const timer = useTimer(props);
provideTimeLog();

onBeforeUpdate(settleDrop);

// Re-evaluated every minute so the Done column's "Today" rolls over at midnight.
const now = ref(new Date());
let clock: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    clock = setInterval(() => (now.value = new Date()), 60_000);
});
onBeforeUnmount(() => clearInterval(clock));

// The open card reads straight from the props, so it opens instantly and
// follows the card through moves; it closes by itself if the card is deleted.
const selectedTaskId = useOpenCard();
const selected = computed(() =>
    selectedTaskId.value === null
        ? null
        : findTask(props.board, selectedTaskId.value),
);

const pendingDelete = ref<Task | null>(null);

function onCommand(command: TaskCommand, taskId: number) {
    switch (command) {
        case 'move-right':
            actions.moveTaskRight(taskId);
            break;
        case 'top':
        case 'bottom':
            actions.moveToEdge(props.board, taskId, command);
            break;
        case 'copy':
            actions.copyTask(taskId);
            break;
        case 'delete':
            pendingDelete.value = findTask(props.board, taskId)?.task ?? null;
            break;
    }
}

function confirmDelete() {
    if (pendingDelete.value) {
        actions.deleteTask(pendingDelete.value.id);
    }

    pendingDelete.value = null;
}
</script>

<template>
    <TimerPill
        :timer="timer"
        :board="board"
        :palette="palette"
        :card-open="selected !== null"
    />

    <div class="flex flex-1 items-start gap-3 overflow-x-auto p-4">
        <BoardColumn
            v-for="(column, index) in board"
            :key="column.id"
            :column="column"
            :palette="palette"
            :timezone="timezone"
            :now="now"
            :selected-task-id="selectedTaskId"
            :timer="timer"
            :is-last="index === board.length - 1"
            @drop="actions.moveTask"
            @create="
                (columnId, name) =>
                    actions.createTask(columnId, name, defaultColor)
            "
            @open="(taskId) => (selectedTaskId = taskId)"
            @toggle-sub-task="actions.setSubTaskFinished"
            @command="onCommand"
        />
    </div>

    <TaskDialog
        :task="selected?.task ?? null"
        :column="selected?.column ?? null"
        :board="board"
        :palette="palette"
        :timezone="timezone"
        :timer="timer"
        @close="selectedTaskId = null"
        @toggle-sub-task="actions.setSubTaskFinished"
        @delete="(task) => (pendingDelete = task)"
    />

    <TimeLogDialogs
        :timer="timer"
        :board="board"
        :palette="palette"
        :utc-offset="props.timer.utcOffset"
    />

    <Dialog
        :open="pendingDelete !== null"
        @update:open="(open: boolean) => !open && (pendingDelete = null)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Delete this card?</DialogTitle>
                <DialogDescription>
                    "{{ pendingDelete?.name }}" and its subtasks will be
                    deleted. This cannot be undone.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button variant="outline" @click="pendingDelete = null">
                    Cancel
                </Button>
                <Button variant="destructive" @click="confirmDelete">
                    Delete
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
