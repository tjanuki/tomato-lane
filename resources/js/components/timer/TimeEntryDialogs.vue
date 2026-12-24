<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { toast } from 'vue-sonner';
import TimeEntryForm from '@/components/timer/TimeEntryForm.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useFrontKey } from '@/composables/useFrontKey';
import { useTimeLog } from '@/composables/useTimeLog';
import { TIME_PROPS } from '@/composables/useTimer';
import { formatTime } from '@/lib/timeLog';
import timeEntries from '@/routes/time-entries';
import type { CardChoices } from '@/types/board';

/** Adds, corrects and deletes time. Opened through useTimeLog(). */
defineProps<{ utcOffset: number }>();

const { draft, deleting, version } = useTimeLog();
const formKey = useFrontKey(() => draft.value !== null);
const deleteKey = useFrontKey(() => deleting.value !== null);

// The board has its cards at hand; other pages load a list when it is needed.
const page = usePage<{ board?: CardChoices }>();
const cards = computed(() => page.props.board ?? page.props.cards ?? []);

watch(draft, (opened) => {
    if (opened && !page.props.board && !page.props.cards) {
        router.reload({ only: ['cards'], showProgress: false });
    }
});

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
            only: TIME_PROPS,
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
    <Dialog
        :key="`form-${formKey}`"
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
                :board="cards"
                :utc-offset="utcOffset"
                @close="draft = null"
                @saved="saved"
            />
        </DialogContent>
    </Dialog>

    <Dialog
        :key="`delete-${deleteKey}`"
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
