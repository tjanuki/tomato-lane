import { router, usePage } from '@inertiajs/vue3';
import {
    computed,
    inject,
    onBeforeUnmount,
    onMounted,
    provide,
    reactive,
    ref,
    watch,
} from 'vue';
import type { InjectionKey } from 'vue';
import { toast } from 'vue-sonner';
import { createAlarm } from '@/lib/alarm';
import type { Alarm } from '@/lib/alarm';
import { findTask } from '@/lib/board';
import { canChime, chime, unlockChime } from '@/lib/chime';
import { askForNotices, finishedNotice, showNotice } from '@/lib/notices';
import { optimisticVisit, tempId } from '@/lib/optimisticVisit';
import {
    countdown,
    MINIMUM_SECONDS,
    secondsSince,
    startTimer,
    stopTimer,
    switchMode,
    switchTask,
    takeBreak,
} from '@/lib/timer';
import type { TimerProps } from '@/lib/timer';
import timerRoutes from '@/routes/timer';
import type { Column } from '@/types/board';
import type { TimerMode, TimerSnapshot, TimerTask } from '@/types/timer';

const MODE_KEY = 'timer-mode';

export type TimerState = ReturnType<typeof provideTimer>;

const key: InjectionKey<TimerState> = Symbol('timer');

/**
 * Every page prop that shows time. A page has only some of these; the server
 * skips the others.
 */
export const TIME_PROPS = [
    'timer',
    'board',
    'entries',
    'periods',
    'week',
    'days',
    'months',
];

/** For the moment of logging out, when the props are gone but the layout is not. */
const NOTHING: TimerSnapshot = {
    session: null,
    nextBreakSeconds: 0,
    lastTaskId: null,
    utcOffset: 0,
    today: { seconds: 0, pomodoros: 0, entries: [] },
    tasks: [],
};

/** Only the board page has one. */
type PageProps = { board?: Column[]; timer: TimerSnapshot | null };

/**
 * The one clock behind the panel, the pill in the header and the tab title. It
 * belongs to the layout, so it runs on when the page changes. The
 * countdown is worked out from the start time on every tick, so it is right
 * again as soon as a sleeping laptop wakes up.
 */
export function provideTimer() {
    const page = usePage<PageProps>();
    const snapshot = computed(() => page.props.timer ?? NOTHING);
    const findTimerTask = (id: number): TimerTask | null =>
        findTask(page.props.board ?? [], id)?.task ??
        snapshot.value.tasks.find((task) => task.id === id) ??
        null;

    const now = ref(Date.now());
    let ticker: ReturnType<typeof setInterval> | undefined;
    let alarm: Alarm | undefined;

    const tick = () => {
        const time = Date.now();

        if (Math.floor(time / 1000) !== Math.floor(now.value / 1000)) {
            now.value = time;
        }
    };

    // Another tab may have started or stopped the timer in the meantime.
    const refresh = () => {
        tick();
        router.reload({ only: ['timer'], showProgress: false });
    };

    onMounted(() => {
        if (localStorage.getItem(MODE_KEY) === 'stopwatch') {
            chosenMode.value = 'stopwatch';
        }

        ticker = setInterval(tick, 200);
        // The ticker is slow in a background tab; the end has to be on time.
        alarm = createAlarm(tick);
        watch(
            () => [session.value?.startedAt, session.value?.plannedSeconds],
            () => alarm?.set(untilEnd()),
            { immediate: true },
        );
        window.addEventListener('focus', refresh);
        document.addEventListener('pointerdown', unlockChime, { once: true });
    });
    onBeforeUnmount(() => {
        clearInterval(ticker);
        alarm?.destroy();
        window.removeEventListener('focus', refresh);
        document.removeEventListener('pointerdown', unlockChime);
    });

    const session = computed(() => snapshot.value.session);
    /** Milliseconds until 00:00, or null when there is no such moment ahead. */
    const untilEnd = () => {
        if (!session.value || session.value.plannedSeconds === null) {
            return null;
        }

        const { startedAt, plannedSeconds } = session.value;
        const left = Date.parse(startedAt) + plannedSeconds * 1000 - Date.now();

        return left > 0 ? left : null;
    };
    const working = computed(
        () => session.value !== null && session.value.kind !== 'break',
    );

    // What Start will start; while working, what is running.
    const chosenMode = ref<TimerMode>('pomodoro');
    const mode = computed<TimerMode>(() => {
        if (!session.value) {
            return chosenMode.value;
        }

        return session.value.kind === 'stopwatch' ? 'stopwatch' : 'pomodoro';
    });
    const setMode = (next: TimerMode) => {
        chosenMode.value = next;
        localStorage.setItem(MODE_KEY, next);
    };

    const clock = computed(() =>
        countdown(session.value, now.value, mode.value),
    );

    // After Stop, or a change of mode, the panel stays until it is dismissed.
    // The tab title drops the time after Stop, but not after a change of mode.
    const kept = ref<false | 'stopped' | 'switched'>(false);
    const active = computed(
        () => session.value !== null || kept.value !== false,
    );

    // Between pomodoros the panel offers the last task again, until another
    // one is picked or it is cleared.
    const picked = ref<{ taskId: number | null } | null>(null);
    watch(working, () => (picked.value = null));

    const taskId = computed(() => {
        if (working.value) {
            return session.value!.taskId;
        }

        return picked.value ? picked.value.taskId : snapshot.value.lastTaskId;
    });
    const task = computed(() =>
        taskId.value === null ? null : findTimerTask(taskId.value),
    );

    const finished = computed(() => clock.value.finished);
    watch(finished, (isFinished) => isFinished && chime());

    const notify = (id: number) => {
        const current = session.value;

        if (current?.id === id && finished.value) {
            showNotice(finishedNotice(current.kind, task.value?.name), {
                tag: `timer-${id}`,
                silent: canChime(),
            });
        }
    };
    watch(
        [
            () => session.value?.id,
            () => session.value?.plannedSeconds,
            finished,
        ],
        ([id, planned, isFinished], [oldId, oldPlanned]) => {
            // Only when the clock ran out here, and not when this tab hears of
            // it later or the mode changes to one that is already over.
            if (
                isFinished &&
                id !== undefined &&
                id === oldId &&
                planned === oldPlanned
            ) {
                // Another tab may have ended it in the meantime.
                router.reload({
                    only: ['timer'],
                    showProgress: false,
                    onSuccess: () => notify(id),
                    onNetworkError: () => notify(id),
                });
            }
        },
    );

    const visit = (
        route: Parameters<typeof optimisticVisit>[0],
        data: Record<string, unknown>,
        update: (current: TimerProps) => TimerProps,
    ) => {
        tick();
        optimisticVisit<PageProps>(route, data, TIME_PROPS, (current) => {
            const { board, timer } = update({
                board: current.board ?? [],
                timer: current.timer ?? NOTHING,
            });

            return current.board ? { board, timer } : { timer };
        });
    };

    const endBreak = () => {
        if (session.value?.kind === 'break') {
            const time = Date.now();
            visit(timerRoutes.endBreak(), {}, (current) =>
                stopTimer(current, time),
            );
        }
    };

    /** A card is open on the board, with the panel docked beside it. */
    const cardOpen = ref(false);

    const state = reactive({
        cardOpen,
        /** Whether the timer shows: running, or kept open after it ran. */
        active,
        mode,
        working,
        resting: computed(() => session.value?.kind === 'break'),
        finished,
        text: computed(() => clock.value.text),
        hidden: computed(() => clock.value.hidden),
        progress: computed(() => clock.value.progress),
        /** For the tab title: "24:17 ", or "-------- " while the digits blink off. */
        titlePrefix: computed(() => {
            const time = clock.value.hidden ? '--------' : clock.value.text;

            return session.value || kept.value === 'switched' ? `${time} ` : '';
        }),
        task,
        findTask: findTimerTask,
        /** Whole minutes of the running segment, not yet part of the total. */
        runningMinutes: computed(() =>
            session.value?.taskStartedAt
                ? Math.floor(
                      secondsSince(session.value.taskStartedAt, now.value) / 60,
                  )
                : 0,
        ),
        today: computed(() => snapshot.value.today),
        utcOffset: computed(() => snapshot.value.utcOffset),

        start(id: number, kind: TimerMode = mode.value) {
            askForNotices();
            setMode(kind);
            // Read once: replaying the update later must not restart the clock.
            const time = Date.now();
            const temp = tempId();
            visit(timerRoutes.start(), { task_id: id, kind }, (current) =>
                startTimer(current, id, kind, time, temp),
            );
        },
        stop() {
            kept.value = 'stopped';
            const time = Date.now();

            if (
                session.value &&
                secondsSince(session.value.startedAt, time) < MINIMUM_SECONDS
            ) {
                toast('Session discarded', {
                    id: 'session-discarded',
                    description: `Session lasted less than ${MINIMUM_SECONDS} seconds`,
                });
            }

            visit(timerRoutes.stop(), {}, (current) =>
                stopTimer(current, time),
            );
        },
        takeBreak() {
            askForNotices();
            const time = Date.now();
            const temp = tempId();
            visit(timerRoutes.takeBreak(), {}, (current) =>
                takeBreak(current, time, temp),
            );
        },
        /** Put the timer away, ending the break if there is one. */
        dismiss() {
            kept.value = false;
            endBreak();
        },
        /**
         * Swap pomodoro and stopwatch. Like KanbanFlow, a running clock carries
         * on in the other mode, and a break ends.
         */
        toggleMode() {
            const next = mode.value === 'stopwatch' ? 'pomodoro' : 'stopwatch';
            setMode(next);

            if (working.value) {
                visit(timerRoutes.switchMode(), { kind: next }, (current) =>
                    switchMode(current, next),
                );
            } else {
                endBreak();
                kept.value = 'switched';
            }
        },
        /** Work on another task: now if the timer is running, else next. */
        select(id: number | null) {
            if (!working.value) {
                picked.value = { taskId: id };
            } else if (id !== null) {
                const time = Date.now();
                const temp = tempId();
                visit(timerRoutes.switchTask(), { task_id: id }, (current) =>
                    switchTask(current, id, time, temp),
                );
            }
        },
    });
    provide(key, state);

    return state;
}

export function useTimer(): TimerState {
    const state = inject(key);

    if (!state) {
        throw new Error('useTimer() needs provideTimer() in a parent.');
    }

    return state;
}
