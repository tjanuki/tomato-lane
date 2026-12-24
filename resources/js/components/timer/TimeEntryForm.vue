<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DialogFooter } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { EntryDraft } from '@/composables/useTimeLog';
import { TIME_PROPS } from '@/composables/useTimer';
import {
    addMinutes,
    formatTime,
    minutesBetween,
    parseTime,
} from '@/lib/timeLog';
import { formatDuration, wallClock, WORK_SECONDS } from '@/lib/timer';
import timeEntries from '@/routes/time-entries';
import type { CardChoices } from '@/types/board';

const props = defineProps<{
    draft: EntryDraft;
    board: CardChoices;
    utcOffset: number;
}>();

const emit = defineEmits<{ close: []; saved: [] }>();

const now = wallClock(Date.now(), props.utcOffset);
const { entry } = props.draft;
// An old card may no longer be on the board.
const missingTask = computed(() => {
    const { taskId, taskName } = props.draft;
    const listed = props.board.some((column) =>
        column.tasks.some((task) => task.id === taskId),
    );

    return taskId === null || listed ? null : { taskId, taskName };
});
const workMinutes = WORK_SECONDS / 60;

// A new entry starts out as the 25 minutes that just passed.
const from = ref(formatTime(entry?.from ?? addMinutes(now.time, -workMinutes)));
const to = ref(formatTime(entry?.to ?? now.time));

const form = useForm({
    task_id: props.draft.taskId,
    date: props.draft.date ?? now.date,
    from: '',
    to: '',
});

const minutes = computed(() => {
    const start = parseTime(from.value);
    const end = parseTime(to.value);

    return start && end ? minutesBetween(start, end) : null;
});
const nextDay = computed(() => {
    const start = parseTime(from.value);
    const end = parseTime(to.value);

    return start !== null && end !== null && end < start;
});

let lastFrom = from.value;

function tidyFrom() {
    const time = parseTime(from.value);

    if (!time) {
        return;
    }

    from.value = formatTime(time);

    // Moving a new entry's start moves its end along; a correction does not.
    if (!entry && from.value !== lastFrom) {
        to.value = formatTime(addMinutes(time, workMinutes));
    }

    lastFrom = from.value;
}

function tidyTo() {
    const time = parseTime(to.value);

    if (time) {
        to.value = formatTime(time);
    }
}

function submit() {
    tidyFrom();
    tidyTo();

    form.transform((data) => ({
        ...data,
        // What cannot be read is sent as typed, for the server to refuse.
        from: parseTime(from.value) ?? from.value,
        to: parseTime(to.value) ?? to.value,
    })).submit(entry ? timeEntries.update(entry.id) : timeEntries.store(), {
        only: TIME_PROPS,
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('saved'),
    });
}
</script>

<template>
    <form class="grid gap-4" @submit.prevent="submit">
        <div class="grid gap-2">
            <Label for="entry-task">Task</Label>
            <select
                id="entry-task"
                v-model="form.task_id"
                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
            >
                <option :value="null" disabled>Choose a task…</option>
                <option v-if="missingTask" :value="missingTask.taskId">
                    {{ missingTask.taskName ?? 'Older card' }}
                </option>
                <optgroup
                    v-for="column in board.filter((c) => c.tasks.length > 0)"
                    :key="column.id"
                    :label="column.name"
                >
                    <option
                        v-for="task in column.tasks.filter((t) => t.id > 0)"
                        :key="task.id"
                        :value="task.id"
                    >
                        {{ task.name }}
                    </option>
                </optgroup>
            </select>
            <InputError :message="form.errors.task_id" />
        </div>
        <div class="grid gap-2">
            <Label for="entry-date">Date</Label>
            <Input
                id="entry-date"
                v-model="form.date"
                type="date"
                :max="now.date"
            />
            <InputError :message="form.errors.date" />
        </div>
        <div class="grid grid-cols-3 gap-3">
            <div class="grid gap-2">
                <Label for="entry-from">From</Label>
                <Input
                    id="entry-from"
                    v-model="from"
                    autocomplete="off"
                    @blur="tidyFrom"
                />
            </div>
            <div class="grid gap-2">
                <Label for="entry-to">To</Label>
                <Input
                    id="entry-to"
                    v-model="to"
                    autocomplete="off"
                    @blur="tidyTo"
                />
            </div>
            <div class="grid gap-2">
                <Label as="span">Duration</Label>
                <output
                    for="entry-from entry-to"
                    class="flex h-9 items-center text-sm"
                >
                    {{ minutes === null ? '–' : formatDuration(minutes * 60) }}
                </output>
            </div>
        </div>
        <p v-if="nextDay" class="-mt-2 text-sm text-muted-foreground">
            Ends on the next day.
        </p>
        <InputError
            class="-mt-2"
            :message="form.errors.from ?? form.errors.to"
        />

        <DialogFooter>
            <Button type="button" variant="outline" @click="emit('close')">
                Cancel
            </Button>
            <Button type="submit" :disabled="form.processing">
                {{ entry ? 'Save' : 'Add' }}
            </Button>
        </DialogFooter>
    </form>
</template>
