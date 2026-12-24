import { describe, expect, it } from 'vite-plus/test';
import {
    addMinutes,
    formatTime,
    groupLog,
    groupTaskDays,
    minutesBetween,
    parseTime,
    sortTaskDays,
} from '@/lib/timeLog';
import type { LogEntry } from '@/types/timer';

function entry(id: number, over: Partial<LogEntry> = {}): LogEntry {
    return {
        id,
        taskId: id,
        taskName: `Task ${id}`,
        color: 'blue',
        date: '2026-12-22',
        from: '10:00',
        to: '10:25',
        seconds: 1500,
        type: 'pomodoro',
        sessionId: id,
        completed: true,
        ...over,
    };
}

describe('parseTime', () => {
    it.each([
        ['9', '09:00'],
        ['930a', '09:30'],
        ['9:30 AM', '09:30'],
        ['1401', '14:01'],
        ['2:01pm', '14:01'],
        ['12am', '00:00'],
        ['12:15 p.m.', '12:15'],
        ['0:05', '00:05'],
    ])('reads %s as %s', (input, time) => {
        expect(parseTime(input)).toBe(time);
    });

    it.each(['', 'noon', '2565', '24:00', '13pm', '0am', '9:5', '9:60'])(
        'refuses "%s"',
        (input) => {
            expect(parseTime(input)).toBeNull();
        },
    );
});

describe('times', () => {
    it('formats, adds and measures', () => {
        expect(formatTime('00:05')).toBe('12:05 AM');
        expect(formatTime('13:05')).toBe('1:05 PM');
        expect(parseTime(formatTime('12:00'))).toBe('12:00');
        expect(addMinutes('09:50', 25)).toBe('10:15');
        expect(addMinutes('00:10', -25)).toBe('23:45');
        expect(minutesBetween('09:00', '10:25')).toBe(85);
        expect(minutesBetween('23:30', '00:15')).toBe(45);
    });
});

describe('groupLog', () => {
    it('groups by day, newest first, with totals of finished pomodoros', () => {
        const days = groupLog(
            [
                entry(1, { date: '2026-12-19' }),
                entry(2, { date: '2026-12-21', completed: false }),
                entry(3),
                entry(4, {
                    type: 'manual',
                    sessionId: null,
                    completed: false,
                    seconds: 600,
                }),
            ],
            '2026-12-22',
        );

        expect(days.map((day) => day.label)).toEqual([
            'Today',
            'Yesterday',
            'Saturday 19 December',
        ]);
        expect(days.map((day) => day.seconds)).toEqual([2100, 1500, 1500]);
        expect(days.map((day) => day.pomodoros)).toEqual([1, 0, 1]);
        expect(days[0].items.map((item) => item.entries[0].id)).toEqual([3, 4]);
    });

    it('shows a pomodoro split over two tasks as one item', () => {
        const [day] = groupLog(
            [
                entry(1, {
                    sessionId: 9,
                    from: '10:10',
                    to: '10:33',
                    seconds: 1380,
                }),
                entry(2, {
                    sessionId: 9,
                    from: '10:33',
                    to: '10:36',
                    seconds: 150,
                }),
            ],
            '2026-12-22',
        );

        expect(day.pomodoros).toBe(1);
        expect(day.items).toHaveLength(1);
        expect(day.items[0]).toMatchObject({
            from: '10:10',
            to: '10:36',
            seconds: 1530,
        });
        expect(day.items[0].entries.map((e) => e.taskName)).toEqual([
            'Task 1',
            'Task 2',
        ]);
    });
});

describe('groupTaskDays', () => {
    const rows = groupTaskDays([
        entry(1, { taskId: 7, date: '2026-12-21' }),
        entry(2, { taskId: 7, seconds: 600 }),
        entry(3, { taskId: 8, taskName: 'Task 2', seconds: 2100 }),
        entry(4, { taskId: 7, seconds: 300 }),
    ]);

    it('adds up each card on each day, also when names are the same', () => {
        expect(
            rows.map(({ date, taskId, seconds }) => [date, taskId, seconds]),
        ).toEqual([
            ['2026-12-21', 7, 1500],
            ['2026-12-22', 7, 900],
            ['2026-12-22', 8, 2100],
        ]);
        expect(rows[1].entries.map(({ id }) => id)).toEqual([2, 4]);
    });

    it('sorts either way and keeps the order within a day', () => {
        const order = (...sort: Parameters<typeof sortTaskDays>) =>
            sortTaskDays(...sort).map(({ key }) => key);

        expect(order(rows, { by: 'date', descending: true })).toEqual([
            '2026-12-22|7',
            '2026-12-22|8',
            '2026-12-21|7',
        ]);
        expect(order(rows, { by: 'seconds', descending: false })).toEqual([
            '2026-12-22|7',
            '2026-12-21|7',
            '2026-12-22|8',
        ]);
    });
});
