/** Pure helpers for the time log and the time entry form. */
import { dayLabel } from '@/lib/board';
import type { LogEntry } from '@/types/timer';

/** One line of the log: a pomodoro keeps the tasks it was split over together. */
export type LogItem = {
    key: string;
    type: LogEntry['type'];
    completed: boolean;
    from: string;
    to: string;
    seconds: number;
    entries: LogEntry[];
};

export type LogDay = {
    date: string;
    label: string;
    seconds: number;
    pomodoros: number;
    items: LogItem[];
};

/** Newest day first, oldest item first within a day. */
export function groupLog(entries: LogEntry[], today: string): LogDay[] {
    const items = new Map<string, LogItem & { date: string }>();

    for (const entry of entries) {
        const key = entry.sessionId
            ? `session-${entry.sessionId}`
            : `entry-${entry.id}`;
        const item = items.get(key);

        // An entry moved to another day by hand gets a line of its own there.
        if (item && item.date === entry.date) {
            item.to = entry.to;
            item.seconds += entry.seconds;
            item.entries.push(entry);
        } else {
            items.set(item ? `${key}-${entry.id}` : key, {
                key: item ? `${key}-${entry.id}` : key,
                date: entry.date,
                type: entry.type,
                completed: entry.completed,
                from: entry.from,
                to: entry.to,
                seconds: entry.seconds,
                entries: [entry],
            });
        }
    }

    const days = new Map<string, LogDay>();

    for (const { date, ...item } of items.values()) {
        const day = days.get(date) ?? {
            date,
            label: dayLabel(date, today),
            seconds: 0,
            pomodoros: 0,
            items: [],
        };

        day.seconds += item.seconds;
        day.pomodoros += item.completed ? 1 : 0;
        day.items.push(item);
        days.set(date, day);
    }

    return [...days.values()].sort((a, b) => b.date.localeCompare(a.date));
}

/** The time spent on one card on one day. */
export type TaskDay = {
    key: string;
    date: string;
    taskId: number;
    name: string;
    color: string;
    seconds: number;
    entries: LogEntry[];
};

/** One row for each day and card, in the order of their first entry. */
export function groupTaskDays(entries: LogEntry[]): TaskDay[] {
    const rows = new Map<string, TaskDay>();

    for (const entry of entries) {
        const key = `${entry.date}|${entry.taskId}`;
        const row = rows.get(key);

        if (row) {
            row.seconds += entry.seconds;
            row.entries.push(entry);
        } else {
            rows.set(key, {
                key,
                date: entry.date,
                taskId: entry.taskId,
                name: entry.taskName,
                color: entry.color,
                seconds: entry.seconds,
                entries: [entry],
            });
        }
    }

    return [...rows.values()];
}

export type TaskDaySort = { by: 'date' | 'seconds'; descending: boolean };

/** Rows that compare equal keep their order, also when descending. */
export function sortTaskDays(
    rows: TaskDay[],
    { by, descending }: TaskDaySort,
): TaskDay[] {
    const direction = descending ? -1 : 1;

    return [...rows].sort(
        (a, b) =>
            direction *
            (by === 'date'
                ? a.date.localeCompare(b.date)
                : a.seconds - b.seconds),
    );
}

/** "13:05" -> "1:05 PM" */
export function formatTime(time: string): string {
    const [hour, minute] = time.split(':');

    return `${Number(hour) % 12 || 12}:${minute} ${Number(hour) < 12 ? 'AM' : 'PM'}`;
}

/**
 * Read a typed time: "9", "930a", "1401", "2:01 pm". Returns "HH:MM", or null
 * when it is not a time of day.
 */
export function parseTime(input: string): string | null {
    const match = input
        .trim()
        .toLowerCase()
        .match(/^(\d{1,2})(?:[:.]?(\d{2}))?\s*(?:([ap])\.?m?\.?)?$/);

    if (!match) {
        return null;
    }

    let hour = Number(match[1]);
    const minute = Number(match[2] ?? 0);

    if (match[3]) {
        if (hour < 1 || hour > 12) {
            return null;
        }

        hour = (hour % 12) + (match[3] === 'p' ? 12 : 0);
    }

    if (hour > 23 || minute > 59) {
        return null;
    }

    return [hour, minute]
        .map((part) => String(part).padStart(2, '0'))
        .join(':');
}

const toMinutes = (time: string) =>
    Number(time.slice(0, 2)) * 60 + Number(time.slice(3));

/** "09:50" + 25 -> "10:15", past midnight if need be. */
export function addMinutes(time: string, minutes: number): string {
    const total = (toMinutes(time) + minutes + 24 * 60) % (24 * 60);

    return [Math.floor(total / 60), total % 60]
        .map((part) => String(part).padStart(2, '0'))
        .join(':');
}

/** Minutes between two times; a "to" before "from" is on the next day. */
export function minutesBetween(from: string, to: string): number {
    return (toMinutes(to) - toMinutes(from) + 24 * 60) % (24 * 60);
}
