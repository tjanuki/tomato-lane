export type TimerMode = 'pomodoro' | 'stopwatch';

export type TimerTask = { id: number; name: string; color: string };

export type TimerSession = {
    /** Negative while an optimistic start is waiting for the server. */
    id: number;
    kind: TimerMode | 'break';
    /** ISO 8601 in UTC, whole seconds. */
    startedAt: string;
    /** Null for a stopwatch, which counts up. */
    plannedSeconds: number | null;
    /** The task being worked on; null during a break. */
    taskId: number | null;
    taskStartedAt: string | null;
};

/** Date and times are on the user's clock, worked out by the server. */
export type TimeEntry = {
    id: number;
    taskId: number;
    /** YYYY-MM-DD, the day it started. */
    date: string;
    /** HH:MM, 24-hour. */
    from: string;
    /** Null while running. */
    to: string | null;
};

/** A finished entry in the time log. */
export type LogEntry = TimeEntry & {
    to: string;
    taskName: string;
    color: string;
    seconds: number;
    type: TimerMode | 'manual';
    /** Entries of one pomodoro share it; null when added by hand. */
    sessionId: number | null;
    /** Part of a pomodoro that reached 00:00. */
    completed: boolean;
};

export type LogPeriod =
    | 'today'
    | 'week'
    | 'two-weeks'
    | 'month'
    | 'two-months'
    | 'all';

export type TimeLogFilters = {
    /** Either a period, or the days from and to (YYYY-MM-DD, both included). */
    period?: LogPeriod;
    from?: string;
    to?: string;
    /** Only projects that count toward the weekly report. */
    projects?: 'default';
    /** Only cards of this colour. */
    color?: string;
    type?: LogEntry['type'];
    task_id?: number;
};

export type TimerSnapshot = {
    session: TimerSession | null;
    nextBreakSeconds: number;
    lastTaskId: number | null;
    /** Minutes the user's clock is ahead of UTC right now. */
    utcOffset: number;
    today: {
        /** Finished entries only. */
        seconds: number;
        pomodoros: number;
        /** The latest two, newest first. */
        entries: TimeEntry[];
    };
    /** The cards that the ids above are about. */
    tasks: TimerTask[];
};
