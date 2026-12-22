/**
 * Pure timer logic. The updates mirror App\Timer\Timer on the server and never
 * mutate their input, so they can run inside Inertia's optimistic callbacks.
 */
import type { Column } from '@/types/board';
import type { TimerSession, TimerSnapshot } from '@/types/timer';

export const WORK_SECONDS = 25 * 60;
const MINIMUM_SECONDS = 15;

export type TimerProps = { board: Column[]; timer: TimerSnapshot };

export function secondsSince(iso: string, now: number): number {
    return Math.max(0, Math.floor((now - Date.parse(iso)) / 1000));
}

/** Whole seconds, like the server's timestamps. */
function stamp(now: number): string {
    return new Date(Math.floor(now / 1000) * 1000).toISOString();
}

/** 1457 -> "24:17" */
export function formatClock(seconds: number): string {
    const minutes = Math.floor(seconds / 60);

    return [minutes, seconds % 60]
        .map((part) => String(part).padStart(2, '0'))
        .join(':');
}

/** 4500 -> "1h 15m" */
export function formatDuration(seconds: number): string {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);

    return hours > 0 ? `${hours}h ${minutes}m` : `${minutes}m`;
}

export type Countdown = {
    text: string;
    finished: boolean;
    /** At 00:00 the digits blink: one second on, one second off. */
    hidden: boolean;
};

export function countdown(
    session: TimerSession | null,
    now: number,
): Countdown {
    if (!session) {
        return {
            text: formatClock(WORK_SECONDS),
            finished: false,
            hidden: false,
        };
    }

    const left = session.plannedSeconds - secondsSince(session.startedAt, now);

    return {
        text: formatClock(Math.max(0, left)),
        finished: left <= 0,
        hidden: left <= 0 && Math.abs(left) % 2 === 1,
    };
}

/** End the running session and book its time on the task. */
function close({ board, timer }: TimerProps, now: number): TimerProps {
    const { session, today } = timer;

    if (!session) {
        return { board, timer };
    }

    const idle = { ...timer, session: null };

    if (session.kind === 'break') {
        return { board, timer: idle };
    }

    const elapsed = secondsSince(session.startedAt, now);

    if (elapsed < MINIMUM_SECONDS) {
        return {
            board,
            timer: {
                ...idle,
                today: {
                    ...today,
                    entries: today.entries.filter((entry) => entry.endedAt),
                },
            },
        };
    }

    const spent = session.taskStartedAt
        ? secondsSince(session.taskStartedAt, now)
        : 0;

    return {
        board: board.map((column) => ({
            ...column,
            tasks: column.tasks.map((task) =>
                task.id === session.taskId
                    ? { ...task, secondsSpent: task.secondsSpent + spent }
                    : task,
            ),
        })),
        timer: {
            ...idle,
            lastTaskId: session.taskId,
            today: {
                seconds: today.seconds + spent,
                pomodoros:
                    today.pomodoros +
                    (elapsed >= session.plannedSeconds ? 1 : 0),
                entries: today.entries.map((entry) =>
                    entry.endedAt ? entry : { ...entry, endedAt: stamp(now) },
                ),
            },
        },
    };
}

function open(
    timer: TimerSnapshot,
    session: TimerSession,
    now: number,
): TimerSnapshot {
    const { taskId } = session;

    if (taskId === null) {
        return { ...timer, session };
    }

    return {
        ...timer,
        session: { ...session, taskStartedAt: stamp(now) },
        lastTaskId: taskId,
        today: {
            ...timer.today,
            entries: [
                {
                    id: session.id,
                    taskId,
                    startedAt: stamp(now),
                    endedAt: null,
                },
                ...timer.today.entries,
            ].slice(0, 2),
        },
    };
}

export function startTimer(
    props: TimerProps,
    taskId: number,
    now: number,
    tempId: number,
): TimerProps {
    const { board, timer } = close(props, now);

    return {
        board,
        timer: open(
            timer,
            {
                id: tempId,
                kind: 'pomodoro',
                startedAt: stamp(now),
                plannedSeconds: WORK_SECONDS,
                taskId,
                taskStartedAt: null,
            },
            now,
        ),
    };
}

export function switchTask(
    props: TimerProps,
    taskId: number,
    now: number,
    tempId: number,
): TimerProps {
    const { session } = props.timer;

    if (session?.kind !== 'pomodoro' || session.taskId === taskId) {
        return props;
    }

    // Only the task segment ends here: the session, and so the countdown and
    // the pomodoro count, carries on.
    const { board, timer } = close(
        {
            ...props,
            timer: {
                ...props.timer,
                session: { ...session, plannedSeconds: Infinity },
            },
        },
        now,
    );

    return {
        board,
        timer: open(timer, { ...session, taskId, id: tempId }, now),
    };
}

export function stopTimer(props: TimerProps, now: number): TimerProps {
    return close(props, now);
}

export function takeBreak(
    props: TimerProps,
    now: number,
    tempId: number,
): TimerProps {
    const { board, timer } = close(props, now);

    return {
        board,
        timer: {
            ...timer,
            session: {
                id: tempId,
                kind: 'break',
                startedAt: stamp(now),
                plannedSeconds: timer.nextBreakSeconds,
                taskId: null,
                taskStartedAt: null,
            },
        },
    };
}
