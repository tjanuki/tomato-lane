/** Pure helpers for the dashboard and the statistics. Dates are YYYY-MM-DD. */
import type { PomodoroDays, ReportDay, StatsGroup } from '@/types/reports';

const DAY = 86_400_000;

const toUtc = (date: string) => Date.parse(`${date}T00:00:00Z`);
const toDate = (utc: number) => new Date(utc).toISOString().slice(0, 10);

export function formatDate(
    date: string,
    options: Intl.DateTimeFormatOptions,
): string {
    return new Intl.DateTimeFormat('en-US', {
        timeZone: 'UTC',
        ...options,
    }).format(toUtc(date));
}

/** 5400 -> "1.5" */
export function formatHours(seconds: number, digits = 1): string {
    // Round the size and not the number, so that 0.25 and -0.25 look alike.
    const scale = 10 ** digits;
    const hours = (
        Math.round((Math.abs(seconds) * scale) / 3600) / scale
    ).toFixed(digits);

    return seconds < 0 && Number(hours) !== 0 ? `-${hours}` : hours;
}

/** Spent compared with planned: "+1.5" is over the plan. */
export function formatDifference(planned: number, spent: number): string {
    const hours = formatHours(spent - planned);

    return Number(hours) > 0 ? `+${hours}` : hours;
}

/** YYYY-MM, some months later or earlier. */
export function shiftMonth(month: string, by: number): string {
    const [year, index] = month.split('-').map(Number);

    return toDate(Date.UTC(year, index - 1 + by, 1)).slice(0, 7);
}

export function monthLabel(month: string): string {
    return formatDate(`${month}-01`, { month: 'long', year: 'numeric' });
}

/** The first and last day of a month, YYYY-MM. */
export function monthRange(month: string): { from: string; to: string } {
    const [year, index] = month.split('-').map(Number);

    return { from: `${month}-01`, to: toDate(Date.UTC(year, index, 0)) };
}

export type ReportWeek = {
    days: ReportDay[];
    planned: number;
    spent: number;
};

/** Days that start on a Monday, cut into weeks with their totals. */
export function weeksOf(days: ReportDay[]): ReportWeek[] {
    const weeks: ReportWeek[] = [];

    for (let index = 0; index < days.length; index += 7) {
        const week = days.slice(index, index + 7);
        weeks.push({
            days: week,
            planned: week.reduce((sum, day) => sum + (day.planned ?? 0), 0),
            spent: week.reduce((sum, day) => sum + day.spent, 0),
        });
    }

    return weeks;
}

export type Bucket = { key: string; label: string; tip: string; count: number };

/** Pomodoros per day, week (from Monday) or month, with the empty ones. */
export function bucketDays(
    { from, to, days }: PomodoroDays,
    group: StatsGroup,
): Bucket[] {
    const buckets = new Map<string, Bucket>();

    for (let day = toUtc(from); day <= toUtc(to); day += DAY) {
        const date = toDate(day);
        const key = bucketKey(date, group);
        let bucket = buckets.get(key);

        if (!bucket) {
            bucket = { key, ...bucketText(key, group), count: 0 };
            buckets.set(key, bucket);
        }

        bucket.count += days[date] ?? 0;
    }

    return [...buckets.values()];
}

function bucketKey(date: string, group: StatsGroup): string {
    if (group === 'month') {
        return `${date.slice(0, 7)}-01`;
    }

    if (group === 'week') {
        const sinceMonday = (new Date(toUtc(date)).getUTCDay() + 6) % 7;

        return toDate(toUtc(date) - sinceMonday * DAY);
    }

    return date;
}

function bucketText(key: string, group: StatsGroup) {
    if (group === 'month') {
        return {
            label: formatDate(key, { month: 'short' }),
            tip: formatDate(key, { month: 'long', year: 'numeric' }),
        };
    }

    const short = formatDate(key, { month: 'short', day: 'numeric' });

    return {
        label: short,
        tip:
            group === 'week'
                ? `Week of ${short}`
                : formatDate(key, {
                      weekday: 'long',
                      month: 'long',
                      day: 'numeric',
                  }),
    };
}

export function bucketsCsv(buckets: Bucket[]): string {
    return [
        'Period,Pomodoros',
        ...buckets.map(({ key, count }) => `${key},${count}`),
        '',
    ].join('\n');
}

/** Round gridline values from 0 up to at least max, about five of them. */
export function axisTicks(max: number): number[] {
    const rough = Math.max(max, 1) / 5;
    const magnitude = 10 ** Math.floor(Math.log10(rough));
    const step = Math.max(
        1,
        [1, 2, 5, 10].find((factor) => rough <= factor * magnitude)! *
            magnitude,
    );
    const ticks = [0];

    while (ticks[ticks.length - 1] < max || ticks.length < 2) {
        ticks.push(ticks.length * step);
    }

    return ticks;
}
