import { describe, expect, it } from 'vite-plus/test';
import {
    countdown,
    formatClock,
    formatDuration,
    startTimer,
    stopTimer,
    switchTask,
    takeBreak,
} from '@/lib/timer';
import type { TimerProps } from '@/lib/timer';
import type { Task } from '@/types/board';

const START = Date.parse('2026-12-22T18:00:00Z');
const at = (seconds: number) => START + seconds * 1000;

function task(id: number): Task {
    return {
        id,
        name: `Task ${id}`,
        color: 'blue',
        completedAt: null,
        secondsSpent: 60,
        subTasks: [],
    };
}

function idle(): TimerProps {
    return {
        board: [
            {
                id: 1,
                name: 'Today',
                kind: 'list',
                wipLimit: null,
                tasks: [task(10), task(11)],
            },
        ],
        timer: {
            session: null,
            nextBreakSeconds: 300,
            lastTaskId: null,
            today: { seconds: 0, pomodoros: 3, entries: [] },
        },
    };
}

const spent = (props: TimerProps) =>
    props.board[0].tasks.map((t) => t.secondsSpent);

describe('formatting', () => {
    it('writes clocks and durations', () => {
        expect(formatClock(1457)).toBe('24:17');
        expect(formatClock(0)).toBe('00:00');
        expect(formatDuration(59)).toBe('0m');
        expect(formatDuration(4500)).toBe('1h 15m');
    });
});

describe('countdown', () => {
    const { session } = startTimer(idle(), 10, START, -1).timer;

    it('counts down from the start time', () => {
        expect(countdown(null, START).text).toBe('25:00');
        expect(countdown(session, at(0)).text).toBe('25:00');
        expect(countdown(session, at(43)).text).toBe('24:17');
        expect(countdown(session, at(1499)).finished).toBe(false);
    });

    it('stays at 00:00 and blinks every other second', () => {
        const hidden = [1500, 1501, 1502, 1503].map(
            (second) => countdown(session, at(second)).hidden,
        );

        expect(countdown(session, at(9999)).text).toBe('00:00');
        expect(countdown(session, at(1500)).finished).toBe(true);
        expect(hidden).toEqual([false, true, false, true]);
    });
});

describe('timer updates', () => {
    it('books the time on the task when stopped early', () => {
        const stopped = stopTimer(startTimer(idle(), 10, START, -1), at(600));

        expect(stopped.timer.session).toBeNull();
        expect(stopped.timer.today).toMatchObject({
            seconds: 600,
            pomodoros: 3,
        });
        expect(stopped.timer.today.entries[0].endedAt).toBe(
            '2026-12-22T18:10:00.000Z',
        );
        expect(spent(stopped)).toEqual([660, 60]);
    });

    it('forgets a mis-click', () => {
        const stopped = stopTimer(startTimer(idle(), 10, START, -1), at(14));

        expect(stopped.timer.today.entries).toEqual([]);
        expect(spent(stopped)).toEqual([60, 60]);
    });

    it('keeps the countdown and splits the time when switching task', () => {
        const switched = switchTask(
            startTimer(idle(), 10, START, -1),
            11,
            at(300),
            -2,
        );
        expect(countdown(switched.timer.session, at(300)).text).toBe('20:00');
        expect(switched.timer.session?.plannedSeconds).toBe(1500);
        expect(switched.timer.today.pomodoros).toBe(3);

        const rested = takeBreak(switched, at(1500), -3);
        expect(spent(rested)).toEqual([360, 1260]);
        expect(rested.timer.today.pomodoros).toBe(4);
    });

    it('starts the break at once and remembers the task', () => {
        const rested = takeBreak(
            startTimer(idle(), 10, START, -1),
            at(1506),
            -2,
        );

        expect(rested.timer.session?.kind).toBe('break');
        expect(rested.timer.lastTaskId).toBe(10);
        expect(countdown(rested.timer.session, at(1507)).text).toBe('04:59');
    });
});
