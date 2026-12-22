<script setup lang="ts">
import { ListChecks, Trash2, X } from '@lucide/vue';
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
import TaskTimeLog from '@/components/board/TaskTimeLog.vue';
import TaskTimerMenu from '@/components/board/TaskTimerMenu.vue';
import TimerPanel from '@/components/timer/TimerPanel.vue';
import type { TimerState } from '@/composables/useTimer';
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
    toggleSubTask: [subTaskId: number, finished: boolean];
    delete: [task: Task];
}>();

// The time log replaces the card's details until Back, or the next card.
const showLog = ref(false);
watch(
    () => props.task?.id,
    () => (showLog.value = false),
);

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
                                    {{ task.name }}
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
                                        <dd
                                            class="mt-0.5 flex items-center gap-1.5 text-base capitalize"
                                        >
                                            <span
                                                class="size-4 rounded-full"
                                                :style="{
                                                    backgroundColor: tint.dot,
                                                }"
                                            />
                                            {{ tint.project ?? task.color }}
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

                            <h3
                                class="mt-3.5 flex items-center gap-2 border-y border-black/10 bg-black/5 px-[30px] py-2 text-base font-medium"
                            >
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
                                >
                                    <label class="flex items-center gap-2.5">
                                        <input
                                            type="checkbox"
                                            class="size-5 rounded"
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
                                            :class="{
                                                'line-through opacity-60':
                                                    subTask.finished,
                                            }"
                                        >
                                            {{ subTask.name }}
                                        </span>
                                    </label>
                                </li>
                                <li
                                    v-if="task.subTasks.length === 0"
                                    class="text-sm opacity-75"
                                >
                                    No subtasks yet.
                                </li>
                            </ul>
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
