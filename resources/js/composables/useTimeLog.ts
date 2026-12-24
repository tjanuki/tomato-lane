import { inject, onBeforeUnmount, provide, ref, watch } from 'vue';
import type { InjectionKey, Ref } from 'vue';
import { toast } from 'vue-sonner';
import timeEntries from '@/routes/time-entries';
import type { LogEntry, TimeEntry, TimeLogFilters } from '@/types/timer';

/** What the time entry form opens with. */
export type EntryDraft = {
    /** The entry being corrected; null to add one. */
    entry: (TimeEntry & { taskName?: string }) | null;
    taskId: number | null;
    /** Names a card that is no longer on the board. */
    taskName?: string;
    /** The day to add to; today when null. */
    date: string | null;
};

export type TimeLogState = ReturnType<typeof provideTimeLog>;

const key: InjectionKey<TimeLogState> = Symbol('time log');

/** The log dialogs, which open from many places. The layout has them. */
export function provideTimeLog() {
    const state = {
        logOpen: ref(false),
        draft: ref<EntryDraft | null>(null),
        deleting: ref<TimeEntry | null>(null),
        /** Goes up when an entry is changed, so that open logs load again. */
        version: ref(0),

        openLog() {
            state.logOpen.value = true;
        },
        add(
            taskId: number | null = null,
            date: string | null = null,
            taskName?: string,
        ) {
            state.draft.value = { entry: null, taskId, date, taskName };
        },
        edit(entry: TimeEntry & { taskName?: string }) {
            state.draft.value = {
                entry,
                taskId: entry.taskId,
                taskName: entry.taskName,
                date: entry.date,
            };
        },
        remove(entry: TimeEntry) {
            state.deleting.value = entry;
        },
    };

    provide(key, state);

    return state;
}

export function useTimeLog(): TimeLogState {
    const state = inject(key);

    if (!state) {
        throw new Error('useTimeLog() needs provideTimeLog() in a parent.');
    }

    return state;
}

/** Load finished entries, now and whenever the filters or the log change. */
export function useLogEntries(
    filters: () => TimeLogFilters,
    /** Changes when the timer does: a stopped timer adds an entry. */
    timerChange: () => unknown,
) {
    const { version } = useTimeLog();
    const entries: Ref<LogEntry[]> = ref([]);
    const today = ref('');
    /** Only the first load shows a loader; later ones replace the list. */
    const loading = ref(true);
    let request: AbortController | undefined;

    const load = async () => {
        request?.abort();
        const current = (request = new AbortController());

        try {
            const response = await fetch(
                timeEntries.index({ query: filters() }).url,
                {
                    headers: { Accept: 'application/json' },
                    signal: current.signal,
                },
            );

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const log = (await response.json()) as {
                today: string;
                entries: LogEntry[];
            };

            today.value = log.today;
            entries.value = log.entries;
            loading.value = false;
        } catch {
            if (!current.signal.aborted) {
                loading.value = false;
                toast.error('Could not load the time log.');
            }
        }
    };

    watch(
        [() => JSON.stringify(filters()), version, timerChange],
        () => void load(),
        { immediate: true },
    );
    onBeforeUnmount(() => request?.abort());

    return { entries, today, loading };
}
