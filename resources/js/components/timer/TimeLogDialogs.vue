<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import TimeEntryForm from '@/components/timer/TimeEntryForm.vue';
import TimerLogDialog from '@/components/timer/TimerLogDialog.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { TimerState } from '@/composables/useTimer';
import { useTimeLog } from '@/composables/useTimeLog';
import { formatTime } from '@/lib/timeLog';
import timeEntries from '@/routes/time-entries';
import type { Column, Palette } from '@/types/board';

defineProps<{
    timer: TimerState;
    board: Column[];
    palette: Palette;
    utcOffset: number;
}>();

const { draft, deleting, version } = useTimeLog();

function saved() {
    draft.value = null;
    version.value++;
}

const deletingText = computed(() => {
    const entry = deleting.value;

    if (!entry) {
        return '';
    }

    return entry.to
        ? `The time from ${formatTime(entry.from)} to ${formatTime(entry.to)} will be deleted. This cannot be undone.`
        : `The time since ${formatTime(entry.from)} will not be logged, and the timer stops.`;
});

function confirmDelete() {
    if (deleting.value) {
        router.visit(timeEntries.destroy(deleting.value.id), {
            only: ['board', 'timer'],
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => version.value++,
            onNetworkError: () => {
                toast.error('Could not reach the server.');
            },
        });
    }

    deleting.value = null;
}
</script>

<template>
    <TimerLogDialog :timer="timer" :palette="palette" :utc-offset="utcOffset" />

    <Dialog
        :open="draft !== null"
        @update:open="(open: boolean) => !open && (draft = null)"
    >
        <DialogContent class="sm:max-w-md" :aria-describedby="undefined">
            <DialogHeader>
                <DialogTitle>
                    {{ draft?.entry ? 'Edit time' : 'Add time manually' }}
                </DialogTitle>
            </DialogHeader>
            <TimeEntryForm
                v-if="draft"
                :draft="draft"
                :board="board"
                :utc-offset="utcOffset"
                @close="draft = null"
                @saved="saved"
            />
        </DialogContent>
    </Dialog>

    <Dialog
        :open="deleting !== null"
        @update:open="(open: boolean) => !open && (deleting = null)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{
                        deleting?.to
                            ? 'Delete this time entry?'
                            : 'Discard the running time?'
                    }}
                </DialogTitle>
                <DialogDescription>{{ deletingText }}</DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button variant="outline" @click="deleting = null">
                    Cancel
                </Button>
                <Button variant="destructive" @click="confirmDelete">
                    {{ deleting?.to ? 'Delete' : 'Discard' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
