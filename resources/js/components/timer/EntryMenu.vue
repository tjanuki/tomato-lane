<script setup lang="ts">
import { EllipsisVertical, Pencil, Trash2 } from '@lucide/vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTimeLog } from '@/composables/useTimeLog';
import type { TimeEntry } from '@/types/timer';

/** The ⋮ of a log line; a pomodoro split over tasks has several entries. */
defineProps<{ entries: (TimeEntry & { taskName?: string })[] }>();

const log = useTimeLog();
</script>

<template>
    <DropdownMenu :modal="false">
        <DropdownMenuTrigger
            class="flex h-6 w-5 shrink-0 items-center justify-center rounded opacity-60 hover:opacity-100"
            aria-label="Time entry options"
        >
            <EllipsisVertical class="size-[18px]" />
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
            <template v-for="entry in entries" :key="entry.id">
                <DropdownMenuLabel
                    v-if="entries.length > 1"
                    class="max-w-60 truncate"
                >
                    {{ entry.taskName }}
                </DropdownMenuLabel>
                <DropdownMenuItem v-if="entry.to" @select="log.edit(entry)">
                    <Pencil /> Edit
                </DropdownMenuItem>
                <DropdownMenuItem @select="log.remove(entry)">
                    <Trash2 /> {{ entry.to ? 'Delete' : 'Discard' }}
                </DropdownMenuItem>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
