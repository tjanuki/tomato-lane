<script setup lang="ts">
import { ChevronDown, Plus } from '@lucide/vue';
import ColorMenu from '@/components/board/ColorMenu.vue';
import EditableText from '@/components/board/EditableText.vue';
import EntryMenu from '@/components/timer/EntryMenu.vue';
import { Button } from '@/components/ui/button';
import { useTimeLog } from '@/composables/useTimeLog';
import { projectName } from '@/lib/board';
import type { TaskChanges } from '@/lib/board';
import { formatTime } from '@/lib/timeLog';
import type { TaskDay } from '@/lib/timeLog';
import { formatDuration } from '@/lib/timer';
import type { Palette } from '@/types/board';

/** An opened row of the task list: the card, and its time on that day. */
defineProps<{ row: TaskDay; palette: Palette }>();
defineEmits<{ update: [changes: TaskChanges] }>();

const log = useTimeLog();

const types = {
    pomodoro: 'Pomodoro',
    stopwatch: 'Stopwatch',
    manual: 'Added manually',
};
</script>

<template>
    <div class="grid gap-4 rounded-lg bg-muted/50 p-4 md:grid-cols-2">
        <dl class="grid content-start gap-3">
            <div>
                <dt class="text-xs text-muted-foreground">Name</dt>
                <dd class="mt-0.5">
                    <EditableText
                        :value="row.name"
                        label="Name"
                        :maxlength="255"
                        required
                        @save="(name) => $emit('update', { name })"
                    />
                </dd>
            </div>
            <div>
                <dt class="text-xs text-muted-foreground">Project</dt>
                <dd class="mt-0.5">
                    <ColorMenu
                        :palette="palette"
                        :selected="row.color"
                        label="Change the project"
                        class="-mx-1.5 flex items-center gap-1.5 rounded px-1.5 py-0.5 hover:bg-black/5"
                        @pick="(color) => $emit('update', { color })"
                    >
                        <span
                            class="size-2.5 rounded-full"
                            :style="{ backgroundColor: palette[row.color].dot }"
                        />
                        {{ projectName(palette, row.color) }}
                        <ChevronDown class="size-4 opacity-60" />
                    </ColorMenu>
                </dd>
            </div>
            <p class="text-xs text-muted-foreground">
                The name and project belong to the card, so they change on all
                its days.
            </p>
        </dl>

        <div>
            <ul class="divide-y divide-border">
                <li
                    v-for="entry in row.entries"
                    :key="entry.id"
                    class="flex h-9 items-center gap-3"
                    data-test="task-day-entry"
                >
                    <span class="tabular-nums">
                        {{ formatTime(entry.from) }} –
                        {{ formatTime(entry.to) }}
                    </span>
                    <span class="flex-1 truncate text-muted-foreground">
                        {{ types[entry.type] }}
                    </span>
                    <span class="tabular-nums">
                        {{ formatDuration(entry.seconds) }}
                    </span>
                    <EntryMenu :entries="[entry]" />
                </li>
            </ul>
            <Button
                variant="outline"
                size="sm"
                class="mt-2"
                @click="log.add(row.taskId, row.date, row.name)"
            >
                <Plus /> Add time
            </Button>
        </div>
    </div>
</template>
