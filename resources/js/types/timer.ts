export type TimerSession = {
    /** Negative while an optimistic start is waiting for the server. */
    id: number;
    kind: 'pomodoro' | 'break';
    /** ISO 8601 in UTC, whole seconds. */
    startedAt: string;
    plannedSeconds: number;
    /** The task being worked on; null during a break. */
    taskId: number | null;
    taskStartedAt: string | null;
};

export type TimeEntry = {
    id: number;
    taskId: number;
    startedAt: string;
    /** Null while running. */
    endedAt: string | null;
};

export type TimerSnapshot = {
    session: TimerSession | null;
    nextBreakSeconds: number;
    lastTaskId: number | null;
    today: {
        /** Finished entries only. */
        seconds: number;
        pomodoros: number;
        /** The latest two, newest first. */
        entries: TimeEntry[];
    };
};
