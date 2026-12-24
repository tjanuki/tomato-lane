import { describe, expect, it } from 'vite-plus/test';
import {
    axisTicks,
    bucketDays,
    bucketsCsv,
    formatDifference,
    formatHours,
    monthRange,
    shiftMonth,
    weeksOf,
} from '@/lib/reports';

describe('formatHours', () => {
    it('rounds to a tenth and never shows -0.0', () => {
        expect(formatHours(5400)).toBe('1.5');
        expect(formatHours(-5400)).toBe('-1.5');
        expect(formatHours(-60)).toBe('0.0');
        expect(formatHours(900)).toBe('0.3');
        expect(formatHours(-900)).toBe('-0.3');
    });

    it('takes more digits', () => {
        expect(formatHours(3492, 2)).toBe('0.97');
        expect(formatHours(-10, 2)).toBe('0.00');
    });
});

describe('formatDifference', () => {
    it('marks what is over the plan', () => {
        expect(formatDifference(3600, 9000)).toBe('+1.5');
        expect(formatDifference(9000, 3600)).toBe('-1.5');
        expect(formatDifference(3600, 3660)).toBe('0.0');
    });
});

describe('monthRange', () => {
    it('knows the last day', () => {
        expect(monthRange('2028-02')).toEqual({
            from: '2028-02-01',
            to: '2028-02-29',
        });
        expect(monthRange('2026-12').to).toBe('2026-12-31');
    });
});

describe('shiftMonth', () => {
    it('crosses the year', () => {
        expect(shiftMonth('2026-12', 1)).toBe('2027-01');
        expect(shiftMonth('2026-01', -1)).toBe('2025-12');
    });
});

describe('weeksOf', () => {
    it('totals each week and counts a day without a plan as 0', () => {
        const days = Array.from({ length: 14 }, (_, index) => ({
            date: `2026-07-${String(6 + index).padStart(2, '0')}`,
            planned: index === 0 ? null : 3600,
            spent: index < 7 ? 1800 : 0,
        }));

        expect(
            weeksOf(days).map(({ planned, spent }) => [planned, spent]),
        ).toEqual([
            [6 * 3600, 7 * 1800],
            [7 * 3600, 0],
        ]);
    });
});

describe('bucketDays', () => {
    // A Friday to the Tuesday after the month ends.
    const data = {
        from: '2026-07-24',
        to: '2026-08-04',
        days: { '2026-07-26': 2, '2026-07-27': 3, '2026-08-04': 1 },
    };
    const counts = (group: 'day' | 'week' | 'month') =>
        bucketDays(data, group).map(({ key, count }) => [key, count]);

    it('keeps empty days', () => {
        expect(counts('day')).toHaveLength(12);
        expect(counts('day')[1]).toEqual(['2026-07-25', 0]);
    });

    it('starts weeks on Monday', () => {
        expect(counts('week')).toEqual([
            ['2026-07-20', 2],
            ['2026-07-27', 3],
            ['2026-08-03', 1],
        ]);
    });

    it('groups by month, also in the CSV', () => {
        expect(bucketsCsv(bucketDays(data, 'month'))).toBe(
            'Period,Pomodoros\n2026-07-01,5\n2026-08-01,1\n',
        );
    });
});

describe('axisTicks', () => {
    it('uses round whole steps that reach the maximum', () => {
        expect(axisTicks(0)).toEqual([0, 1]);
        expect(axisTicks(3)).toEqual([0, 1, 2, 3]);
        expect(axisTicks(8.5)).toEqual([0, 2, 4, 6, 8, 10]);
        expect(axisTicks(43)).toEqual([0, 10, 20, 30, 40, 50]);
    });
});
