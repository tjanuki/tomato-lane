/**
 * Pure timer logic. The updates mirror App\Timer\Timer on the server and never
 * mutate their input, so they can run inside Inertia's optimistic callbacks.
 */
import type { Column } from '@/types/board';
import type { TimerMode, TimerSession, TimerSnapshot } from '@/types/timer';

export const WORK_SECONDS = 25 * 60;
/** A session stopped sooner than this is not kept. */
export const MINIMUM_SECONDS = 20;

const plannedSeconds = (kind: TimerMode) =>
    kind === 'stopwatch' ? null : WORK_SECONDS;

export type TimerProps = { board: Column[]; timer: TimerSnapshot };

export function secondsSince(iso: string, now: number): number {
    return Math.max(0, Math.floor((now - Date.parse(iso)) / 1000));
}

/** Whole seconds, like the server's timestamps. */
function stamp(now: number): string {
    return new Date(Math.floor(now / 1000) * 1000).toISOString();
}

/** The user's date and time right now, whatever the browser's own clock zone. */
export function wallClock(
    now: number,
    utcOffset: number,
): { date: string; time: string } {
    const iso = new Date(now + utcOffset * 60_000).toISOString();

    return { date: iso.slice(0, 10), time: iso.slice(11, 16) };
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
    /** At 00:00 a pomodoro blinks: one second on, one off. A break does not. */
    hidden: boolean;
    /** From 0 to 1; a stopwatch has no end and stays at 0. */
    progress: number;
};

export function countdown(
    session: TimerSession | null,
    now: number,
    mode: TimerMode = 'pomodoro',
): Countdown {
    if (!session) {
        return {
            text: formatClock(mode === 'stopwatch' ? 0 : WORK_SECONDS),
            finished: false,
            hidden: false,
            progress: 0,
        };
    }

    const elapsed = secondsSince(session.startedAt, now);

    if (session.plannedSeconds === null) {
        return {
            text: formatClock(elapsed),
            finished: false,
            hidden: false,
            progress: 0,
        };
    }

    const left = session.plannedSeconds - elapsed;

    return {
        text: formatClock(Math.max(0, left)),
        finished: left <= 0,
        hidden:
            session.kind !== 'break' && left <= 0 && Math.abs(left) % 2 === 1,
        progress: Math.min(1, elapsed / session.plannedSeconds),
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
                    entries: today.entries.filter((entry) => entry.to),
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
                    (session.plannedSeconds !== null &&
                    elapsed >= session.plannedSeconds
                        ? 1
                        : 0),
                entries: today.entries.map((entry) =>
                    entry.to
                        ? entry
                        : {
                              ...entry,
                              to: wallClock(now, timer.utcOffset).time,
                          },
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

    const clock = wallClock(now, timer.utcOffset);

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
                    date: clock.date,
                    from: clock.time,
                    to: null,
                },
                ...timer.today.entries,
            ].slice(0, 2),
        },
    };
}

export function startTimer(
    props: TimerProps,
    taskId: number,
    kind: TimerMode,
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
                kind,
                startedAt: stamp(now),
                plannedSeconds: plannedSeconds(kind),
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

    if (!session || session.kind === 'break' || session.taskId === taskId) {
        return props;
    }

    // Only the task segment ends here: the session carries on, so it must not
    // count as a finished pomodoro yet.
    const { board, timer } = close(
        {
            ...props,
            timer: {
                ...props.timer,
                session: { ...session, plannedSeconds: null },
            },
        },
        now,
    );

    return {
        board,
        timer: open(timer, { ...session, taskId, id: tempId }, now),
    };
}

/** Show the running clock the other way; the time so far counts either way. */
export function switchMode(props: TimerProps, kind: TimerMode): TimerProps {
    const { session } = props.timer;

    if (!session || session.kind === 'break') {
        return props;
    }

    return {
        ...props,
        timer: {
            ...props.timer,
            session: { ...session, kind, plannedSeconds: plannedSeconds(kind) },
        },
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
