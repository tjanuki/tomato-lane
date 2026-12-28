import { describe, expect, it } from 'vite-plus/test';
import { finishedNotice } from '@/lib/notices';

describe('finishedNotice', () => {
    it('says what finished and which task it is about', () => {
        expect(finishedNotice('pomodoro', 'Report')).toEqual({
            title: 'Pomodoro finished',
            body: 'Report. Time for a break.',
        });
        expect(finishedNotice('break', 'Report')).toEqual({
            title: 'Break is over',
            body: 'Next: Report',
        });
    });

    it('does without a task', () => {
        expect(finishedNotice('pomodoro', undefined).body).toBe(
            'Time for a break.',
        );
        expect(finishedNotice('break', undefined).body).toBe(
            'Ready for the next one?',
        );
    });
});
