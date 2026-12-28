export type ReportDay = {
    /** YYYY-MM-DD on the user's calendar. */
    date: string;
    /** Seconds; null when the day is not planned. */
    planned: number | null;
    /** Seconds on default projects. */
    spent: number;
};

/** A day in the preview of a month's plan. Seconds; null is not planned. */
export type PlannedDay = {
    date: string;
    planned: number | null;
    /** As it is stored now. */
    before: number | null;
};

export type ReportPeriod = {
    key: 'today' | 'week' | 'month';
    planned: number;
    spent: number;
    /** All projects with time in the period, biggest first. */
    projects: {
        color: string;
        name: string;
        isDefault: boolean;
        seconds: number;
    }[];
};

export type ReportMonth = { month: string; planned: number; spent: number };

export type StatsPeriod =
    | '7-days'
    | '30-days'
    | '90-days'
    | 'this-month'
    | 'this-year';

export type StatsGroup = 'day' | 'week' | 'month';

export type PomodoroDays = {
    from: string;
    to: string;
    /** Finished pomodoros by date; days without any are left out. */
    days: Record<string, number>;
};
