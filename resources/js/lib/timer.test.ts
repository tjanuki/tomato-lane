import { describe, expect, it } from 'vite-plus/test';
import {
    countdown,
    formatClock,
    formatDuration,
    startTimer,
    stopTimer,
    switchMode,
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
        description: null,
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
            utcOffset: -420,
            today: { seconds: 0, pomodoros: 3, entries: [] },
            tasks: [],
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
    const { session } = startTimer(idle(), 10, 'pomodoro', START, -1).timer;

    it('counts down from the start time', () => {
        expect(countdown(null, START).text).toBe('25:00');
        expect(countdown(session, at(0)).text).toBe('25:00');
        expect(countdown(session, at(43)).text).toBe('24:17');
        expect(countdown(session, at(1499)).finished).toBe(false);
    });

    it('knows how far along it is, and stops at the end', () => {
        const progress = [0, 375, 1500, 9999].map(
            (second) => countdown(session, at(second)).progress,
        );

        expect(progress).toEqual([0, 0.25, 1, 1]);
    });

    it('stays at 00:00 and blinks every other second', () => {
        const hidden = [1500, 1501, 1502, 1503].map(
            (second) => countdown(session, at(second)).hidden,
        );

        expect(countdown(session, at(9999)).text).toBe('00:00');
        expect(countdown(session, at(1500)).finished).toBe(true);
        expect(hidden).toEqual([false, true, false, true]);
    });

    it('does not blink after a break', () => {
        const rest = { ...session!, kind: 'break' as const };
        const ended = [1500, 1501, 1502].map((second) =>
            countdown(rest, at(second)),
        );

        expect(ended.map(({ finished }) => finished)).toEqual([
            true,
            true,
            true,
        ]);
        expect(ended.some(({ hidden }) => hidden)).toBe(false);
    });
});

describe('timer updates', () => {
    it('books the time on the task when stopped early', () => {
        const stopped = stopTimer(
            startTimer(idle(), 10, 'pomodoro', START, -1),
            at(600),
        );

        expect(stopped.timer.session).toBeNull();
        expect(stopped.timer.today).toMatchObject({
            seconds: 600,
            pomodoros: 3,
        });
        expect(stopped.timer.today.entries[0]).toMatchObject({
            date: '2026-12-22',
            from: '11:00',
            to: '11:10',
        });
        expect(spent(stopped)).toEqual([660, 60]);
    });

    it('forgets a mis-click', () => {
        const stopped = stopTimer(
            startTimer(idle(), 10, 'pomodoro', START, -1),
            at(19),
        );

        expect(stopped.timer.today.entries).toEqual([]);
        expect(spent(stopped)).toEqual([60, 60]);
    });

    it('keeps the countdown and splits the time when switching task', () => {
        const switched = switchTask(
            startTimer(idle(), 10, 'pomodoro', START, -1),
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
            startTimer(idle(), 10, 'pomodoro', START, -1),
            at(1506),
            -2,
        );

        expect(rested.timer.session?.kind).toBe('break');
        expect(rested.timer.lastTaskId).toBe(10);
        expect(countdown(rested.timer.session, at(1507)).text).toBe('04:59');
    });

    it('runs a stopwatch up, and never counts it as a pomodoro', () => {
        const running = startTimer(idle(), 10, 'stopwatch', START, -1);

        expect(countdown(null, START, 'stopwatch').text).toBe('00:00');
        expect(countdown(running.timer.session, at(65)).text).toBe('01:05');
        expect(countdown(running.timer.session, at(6000))).toEqual({
            text: '100:00',
            finished: false,
            hidden: false,
            progress: 0,
        });

        const { today } = stopTimer(running, at(6000)).timer;
        expect(today).toMatchObject({ seconds: 6000, pomodoros: 3 });
    });

    it('keeps the time when the mode changes while running', () => {
        const running = startTimer(idle(), 10, 'pomodoro', START, -1);
        const stopwatch = switchMode(running, 'stopwatch');
        const text = (props: TimerProps, second: number) =>
            countdown(props.timer.session, at(second)).text;

        expect(text(running, 4)).toBe('24:56');
        expect(text(stopwatch, 4)).toBe('00:04');
        expect(text(switchMode(stopwatch, 'pomodoro'), 4)).toBe('24:56');
        expect(stopwatch.timer.today).toEqual(running.timer.today);

        // Past 25 minutes: due for a break one way, still counting the other.
        expect(countdown(running.timer.session, at(1600)).finished).toBe(true);
        expect(text(stopwatch, 1600)).toBe('26:40');
    });
});
