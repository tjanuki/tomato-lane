import { router } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import { findTask } from '@/lib/board';
import { chime, unlockChime } from '@/lib/chime';
import { optimisticVisit, tempId } from '@/lib/optimisticVisit';
import {
    countdown,
    secondsSince,
    startTimer,
    stopTimer,
    switchTask,
    takeBreak,
} from '@/lib/timer';
import type { TimerProps } from '@/lib/timer';
import timerRoutes from '@/routes/timer';

export type TimerState = ReturnType<typeof useTimer>;

/**
 * The one clock behind the panel, the toolbar pill and the tab title. The
 * countdown is worked out from the start time on every tick, so it is right
 * again as soon as a sleeping laptop wakes up.
 */
export function useTimer(props: Readonly<TimerProps>) {
    const now = ref(Date.now());
    let ticker: ReturnType<typeof setInterval> | undefined;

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
        ticker = setInterval(tick, 200);
        window.addEventListener('focus', refresh);
        document.addEventListener('pointerdown', unlockChime, { once: true });
    });
    onBeforeUnmount(() => {
        clearInterval(ticker);
        window.removeEventListener('focus', refresh);
        document.removeEventListener('pointerdown', unlockChime);
    });

    const session = computed(() => props.timer.session);
    const clock = computed(() => countdown(session.value, now.value));
    const working = computed(() => session.value?.kind === 'pomodoro');

    // Between pomodoros the panel offers the last task again, until another
    // one is picked or it is cleared.
    const picked = ref<{ taskId: number | null } | null>(null);
    watch(working, () => (picked.value = null));

    const taskId = computed(() => {
        if (working.value) {
            return session.value!.taskId;
        }

        return picked.value ? picked.value.taskId : props.timer.lastTaskId;
    });
    const task = computed(() =>
        taskId.value === null
            ? null
            : (findTask(props.board, taskId.value)?.task ?? null),
    );

    const finished = computed(() => clock.value.finished);
    watch(finished, (isFinished) => isFinished && chime());

    const visit = (
        route: Parameters<typeof optimisticVisit>[0],
        data: Record<string, unknown>,
        update: (current: TimerProps) => TimerProps,
    ) => {
        tick();
        optimisticVisit<TimerProps>(route, data, ['board', 'timer'], update);
    };

    return reactive({
        active: computed(() => session.value !== null),
        working,
        resting: computed(() => session.value?.kind === 'break'),
        finished,
        text: computed(() => clock.value.text),
        hidden: computed(() => clock.value.hidden),
        /** "24:17 Board", or "-------- Board" while the digits blink off. */
        title: computed(() => {
            const time = clock.value.hidden ? '--------' : clock.value.text;

            return session.value ? `${time} Board` : 'Board';
        }),
        task,
        /** Whole minutes of the running segment, not yet part of the total. */
        runningMinutes: computed(() =>
            session.value?.taskStartedAt
                ? Math.floor(
                      secondsSince(session.value.taskStartedAt, now.value) / 60,
                  )
                : 0,
        ),
        today: computed(() => props.timer.today),

        start(id: number) {
            // Read once: replaying the update later must not restart the clock.
            const time = Date.now();
            const temp = tempId();
            visit(timerRoutes.start(), { task_id: id }, (current) =>
                startTimer(current, id, time, temp),
            );
        },
        stop() {
            const time = Date.now();
            visit(timerRoutes.stop(), {}, (current) =>
                stopTimer(current, time),
            );
        },
        takeBreak() {
            const time = Date.now();
            const temp = tempId();
            visit(timerRoutes.takeBreak(), {}, (current) =>
                takeBreak(current, time, temp),
            );
        },
        endBreak() {
            const time = Date.now();
            visit(timerRoutes.endBreak(), {}, (current) =>
                stopTimer(current, time),
            );
        },
        /** Work on another task: now if a pomodoro is running, else next. */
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
}
