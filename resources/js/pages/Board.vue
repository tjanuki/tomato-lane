<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    onBeforeUpdate,
    onMounted,
    ref,
    watchEffect,
} from 'vue';
import { router } from '@inertiajs/vue3';
import { ChartColumn, Columns3Cog, Palette } from '@lucide/vue';
import BoardColumn from '@/components/board/BoardColumn.vue';
import ColumnsDialog from '@/components/board/ColumnsDialog.vue';
import ProjectsDialog from '@/components/board/ProjectsDialog.vue';
import type { TaskCommand } from '@/components/board/TaskCard.vue';
import TaskDialog from '@/components/board/TaskDialog.vue';
import PomodoroStatsDialog from '@/components/reports/PomodoroStatsDialog.vue';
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
const timer = useTimer();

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

// The timer moves from the header to the side of the card.
watchEffect(() => (timer.cardOpen = selected.value !== null));
onBeforeUnmount(() => (timer.cardOpen = false));

const editingProjects = ref(false);
const editingColumns = ref(false);
const showingStats = ref(false);

const toolbar = [
    {
        label: 'Pomodoro statistics',
        icon: ChartColumn,
        open: () => (showingStats.value = true),
    },
    {
        label: 'Edit projects',
        icon: Palette,
        open: () => (editingProjects.value = true),
    },
    {
        label: 'Edit columns',
        icon: Columns3Cog,
        open: () => (editingColumns.value = true),
    },
];

// New cards keep the colour that was chosen last.
const pickedColor = ref<string | null>(null);
const newColor = computed(() => pickedColor.value ?? props.defaultColor);

const showOlder = () =>
    router.reload({
        data: { done: 'all' },
        only: ['board', 'olderDone'],
    });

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
    <Teleport defer to="#page-actions">
        <Button
            v-for="item in toolbar"
            :key="item.label"
            variant="ghost"
            size="icon"
            class="size-8 text-muted-foreground"
            :title="item.label"
            :aria-label="item.label"
            @click="item.open"
        >
            <component :is="item.icon" />
        </Button>
    </Teleport>

    <!-- The column headers stay in place: the cards scroll below them, column by
         column, and only sideways does the board move as a whole. -->
    <div
        data-fill-window
        class="flex min-h-0 flex-1 overflow-x-auto overflow-y-hidden md:rounded-b-xl"
    >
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
            :new-color="newColor"
            :older-count="column.kind === 'done' ? olderDone : 0"
            @drop="actions.moveTask"
            @create="
                (columnId, name) => actions.createTask(columnId, name, newColor)
            "
            @pick-color="(color) => (pickedColor = color)"
            @edit-projects="editingProjects = true"
            @show-older="showOlder"
            @open="(taskId) => (selectedTaskId = taskId)"
            @toggle-sub-task="actions.setSubTaskFinished"
            @command="onCommand"
        />
        <!-- Carries the header strip on to the edge of the window. -->
        <div class="flex-1" aria-hidden="true">
            <div class="h-10 border-b border-border bg-muted" />
        </div>
    </div>

    <TaskDialog
        :task="selected?.task ?? null"
        :column="selected?.column ?? null"
        :board="board"
        :palette="palette"
        :timezone="timezone"
        :timer="timer"
        @close="selectedTaskId = null"
        @update="actions.updateTask"
        @toggle-sub-task="actions.setSubTaskFinished"
        @add-sub-task="actions.addSubTask"
        @delete-sub-task="actions.deleteSubTask"
        @edit-projects="editingProjects = true"
        @delete="(task) => (pendingDelete = task)"
    />

    <ProjectsDialog
        v-model:open="editingProjects"
        :projects="projects"
        :palette="palette"
    />
    <ColumnsDialog
        v-model:open="editingColumns"
        :board="board"
        @add="actions.addColumn"
        @update="actions.updateColumn"
        @reorder="actions.reorderColumns"
        @delete="actions.deleteColumn"
    />
    <PomodoroStatsDialog v-model:open="showingStats" />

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
