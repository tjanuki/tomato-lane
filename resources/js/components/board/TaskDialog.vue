<script setup lang="ts">
import { AlignLeft, ChevronDown, ListChecks, Trash2, X } from '@lucide/vue';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';
import ColorMenu from '@/components/board/ColorMenu.vue';
import EditableText from '@/components/board/EditableText.vue';
import TaskTimeLog from '@/components/board/TaskTimeLog.vue';
import TaskTimerMenu from '@/components/board/TaskTimerMenu.vue';
import TimerPanel from '@/components/timer/TimerPanel.vue';
import type { TimerState } from '@/composables/useTimer';
import type { TaskChanges } from '@/lib/board';
import { formatDuration } from '@/lib/timer';
import type { Column, Palette, Task } from '@/types/board';

/**
 * An open card, laid out like KanbanFlow: the card centred in the window, the
 * timer (260px) 15px to its left and the actions to its right. In a window
 * under 1152px the timer stops at the left edge and the card follows it. The
 * timer is inside the dialog so that it stays bright, clickable and reachable
 * by keyboard.
 */
const props = defineProps<{
    task: Task | null;
    column: Column | null;
    board: Column[];
    palette: Palette;
    timezone: string;
    timer: TimerState;
}>();

const emit = defineEmits<{
    close: [];
    update: [taskId: number, changes: TaskChanges];
    toggleSubTask: [subTaskId: number, finished: boolean];
    addSubTask: [taskId: number, name: string];
    deleteSubTask: [subTaskId: number];
    editProjects: [];
    delete: [task: Task];
}>();

// The time log replaces the card's details until Back, or the next card.
const showLog = ref(false);
watch(
    () => props.task?.id,
    () => {
        showLog.value = false;
        newSubTask.value = '';
    },
);

const newSubTask = ref('');

function addSubTask() {
    const name = newSubTask.value.trim();

    if (props.task && name !== '') {
        emit('addSubTask', props.task.id, name);
        newSubTask.value = '';
    }
}

const tint = computed(() =>
    props.task
        ? (props.palette[props.task.color] ?? props.palette.white)
        : null,
);

const doneCount = computed(
    () => props.task?.subTasks.filter((subTask) => subTask.finished).length,
);

const completed = computed(() =>
    props.task?.completedAt
        ? new Intl.DateTimeFormat('en-GB', {
              timeZone: props.timezone,
              dateStyle: 'full',
              timeStyle: 'short',
          }).format(new Date(props.task.completedAt))
        : null,
);

// Focus the dialog, not its first button: that would be Stop, one stray press
// of the space bar away from ending the pomodoro.
function focusDialog(event: Event) {
    event.preventDefault();
    (event.target as HTMLElement).focus();
}

const sectionClass =
    'mt-3.5 flex items-center gap-2 border-y border-black/10 bg-black/5 px-[30px] py-2 text-base font-medium';
const actionClass =
    'group flex items-center gap-2.5 text-sm font-bold text-[#444] disabled:opacity-50';
const actionIconClass =
    'flex size-[46px] items-center justify-center rounded-full bg-white shadow-md group-hover:bg-neutral-100';
const actionLabelClass =
    'rounded-sm bg-white px-2.5 py-1 shadow-md group-hover:bg-neutral-100';
</script>

<template>
    <DialogRoot
        :open="task !== null"
        @update:open="(open: boolean) => !open && emit('close')"
    >
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-black/60" />
            <DialogContent
                class="fixed inset-0 z-50 overflow-y-auto outline-none"
                @open-auto-focus="focusDialog"
            >
                <div
                    v-if="task && tint"
                    class="flex min-h-full flex-wrap content-start items-start gap-[15px] pt-[25px] pr-px pb-6 pl-[max(1px,calc(50%-575px))]"
                    @pointerdown.self="emit('close')"
                >
                    <TimerPanel
                        v-if="timer.active"
                        :timer="timer"
                        :board="board"
                        :palette="palette"
                        :open-task-id="task.id"
                    />
                    <!-- Keeps the card still when the timer starts. -->
                    <div
                        v-else
                        class="hidden w-[260px] shrink-0 self-stretch lg:block"
                        @pointerdown="emit('close')"
                    />

                    <article
                        class="relative min-h-[400px] max-w-[600px] flex-1 basis-[340px] rounded pb-6 shadow-lg"
                        :style="{
                            backgroundColor: tint.bg,
                            color: tint.text,
                        }"
                    >
                        <DialogClose
                            class="absolute top-2 right-2 flex size-9 items-center justify-center rounded opacity-60 hover:opacity-100"
                            aria-label="Close"
                        >
                            <X class="size-6" />
                        </DialogClose>

                        <template v-if="showLog">
                            <!-- The dialog keeps its name for screen readers. -->
                            <DialogTitle class="sr-only">
                                {{ task.name }}
                            </DialogTitle>
                            <DialogDescription class="sr-only">
                                Time log
                            </DialogDescription>
                            <TaskTimeLog
                                :task="task"
                                :timer="timer"
                                :color="tint.dot"
                                @back="showLog = false"
                            />
                        </template>
                        <template v-else>
                            <header class="px-[30px] pt-[30px]">
                                <DialogTitle
                                    class="pr-8 text-xl leading-7 font-bold"
                                >
                                    <EditableText
                                        :key="task.id"
                                        :value="task.name"
                                        label="Name"
                                        :maxlength="255"
                                        required
                                        @save="
                                            (name) =>
                                                emit('update', task!.id, {
                                                    name,
                                                })
                                        "
                                    />
                                </DialogTitle>
                                <DialogDescription class="text-sm opacity-75">
                                    {{ column?.name
                                    }}<template v-if="completed">
                                        • Completed {{ completed }}
                                    </template>
                                </DialogDescription>

                                <dl class="mt-3.5 flex gap-12 text-sm">
                                    <div>
                                        <dt class="opacity-75">Color</dt>
                                        <dd class="mt-0.5 text-base">
                                            <ColorMenu
                                                :palette="palette"
                                                :selected="task.color"
                                                label="Change the color"
                                                editable
                                                class="-mx-1.5 flex items-center gap-1.5 rounded px-1.5 hover:bg-black/5"
                                                @pick="
                                                    (color) =>
                                                        emit(
                                                            'update',
                                                            task!.id,
                                                            { color },
                                                        )
                                                "
                                                @edit="emit('editProjects')"
                                            >
                                                <span
                                                    class="size-4 rounded-full"
                                                    :style="{
                                                        backgroundColor:
                                                            tint.dot,
                                                    }"
                                                />
                                                <span class="capitalize">
                                                    {{
                                                        tint.project ??
                                                        task.color
                                                    }}
                                                </span>
                                                <ChevronDown
                                                    class="size-4 opacity-60"
                                                />
                                            </ColorMenu>
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="opacity-75">Time spent</dt>
                                        <dd class="mt-0.5 text-base">
                                            {{
                                                formatDuration(
                                                    task.secondsSpent,
                                                )
                                            }}
                                        </dd>
                                    </div>
                                </dl>
                            </header>

                            <h3 :class="sectionClass">
                                <AlignLeft class="size-5 opacity-70" />
                                Description
                            </h3>
                            <div class="mt-3 px-[30px] text-[15px] leading-6">
                                <EditableText
                                    :key="task.id"
                                    :value="task.description ?? ''"
                                    label="Description"
                                    placeholder="Add a description"
                                    :maxlength="10000"
                                    multiline
                                    @save="
                                        (text) =>
                                            emit('update', task!.id, {
                                                description: text || null,
                                            })
                                    "
                                />
                            </div>

                            <h3 :class="sectionClass">
                                <ListChecks class="size-5 opacity-70" />
                                Subtasks
                                <span class="font-normal opacity-75">
                                    {{ doneCount }} / {{ task.subTasks.length }}
                                </span>
                            </h3>
                            <ul class="mt-[18px] space-y-2.5 px-[30px]">
                                <li
                                    v-for="subTask in task.subTasks"
                                    :key="subTask.id"
                                    class="group/subtask flex items-start gap-2"
                                >
                                    <label
                                        class="flex min-w-0 flex-1 items-start gap-2.5"
                                    >
                                        <input
                                            type="checkbox"
                                            class="mt-0.5 size-5 shrink-0 rounded"
                                            :style="{ accentColor: tint.dot }"
                                            :checked="subTask.finished"
                                            :disabled="subTask.id < 0"
                                            @change="
                                                emit(
                                                    'toggleSubTask',
                                                    subTask.id,
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).checked,
                                                )
                                            "
                                        />
                                        <span
                                            class="min-w-0 wrap-anywhere"
                                            :class="{
                                                'line-through opacity-60':
                                                    subTask.finished,
                                            }"
                                        >
                                            {{ subTask.name }}
                                        </span>
                                    </label>
                                    <button
                                        type="button"
                                        class="flex size-6 shrink-0 items-center justify-center rounded opacity-0 group-hover/subtask:opacity-60 hover:bg-black/10 hover:opacity-100! focus-visible:opacity-100 pointer-coarse:opacity-60"
                                        :disabled="subTask.id < 0"
                                        :title="`Delete ${subTask.name}`"
                                        :aria-label="`Delete ${subTask.name}`"
                                        @click="
                                            emit('deleteSubTask', subTask.id)
                                        "
                                    >
                                        <X class="size-4" />
                                    </button>
                                </li>
                            </ul>
                            <form
                                class="mt-2.5 px-[30px]"
                                @submit.prevent="addSubTask"
                            >
                                <input
                                    v-model="newSubTask"
                                    type="text"
                                    maxlength="255"
                                    placeholder="Add a subtask, then Enter"
                                    aria-label="New subtask"
                                    :disabled="task.id < 0"
                                    class="h-8 w-full rounded border border-black/15 bg-white/50 px-2.5 text-[15px] outline-none placeholder:text-black/50 focus:bg-white/80 focus:ring-2 focus:ring-black/25"
                                />
                            </form>
                        </template>
                    </article>

                    <div class="-ml-[5px] flex flex-col gap-2.5 pt-6">
                        <TaskTimerMenu
                            :button-class="actionClass"
                            :icon-class="actionIconClass"
                            :label-class="actionLabelClass"
                            :disabled="task.id < 0"
                            @start="(mode) => timer.start(task!.id, mode)"
                            @log="showLog = true"
                        />
                        <button
                            type="button"
                            :class="actionClass"
                            @click="emit('delete', task)"
                        >
                            <span :class="actionIconClass">
                                <Trash2 class="size-6" />
                            </span>
                            <span :class="actionLabelClass">Delete</span>
                        </button>
                    </div>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
