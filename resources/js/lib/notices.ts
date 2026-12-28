/** The browser's own notifications, for when the page is not in sight. */
import type { TimerSession } from '@/types/timer';

export type Notice = { title: string; body: string };

/** What to say when a pomodoro or a break reaches 00:00. */
export function finishedNotice(
    kind: TimerSession['kind'],
    taskName: string | undefined,
): Notice {
    if (kind === 'break') {
        return {
            title: 'Break is over',
            body: taskName ? `Next: ${taskName}` : 'Ready for the next one?',
        };
    }

    return {
        title: 'Pomodoro finished',
        body: taskName ? `${taskName}. Time for a break.` : 'Time for a break.',
    };
}

/** Ask once. Browsers want this to come from a click. */
export function askForNotices() {
    if ('Notification' in window && Notification.permission === 'default') {
        void Notification.requestPermission();
    }
}

/**
 * Tabs that show the same notice share its tag, so that it appears once. It is
 * silent when the page makes a sound of its own.
 */
export function showNotice(
    { title, body }: Notice,
    { tag, silent }: { tag: string; silent: boolean },
) {
    if (!('Notification' in window) || Notification.permission !== 'granted') {
        return;
    }

    try {
        const notice = new Notification(title, {
            body,
            tag,
            silent,
            icon: '/apple-touch-icon.png',
        });
        notice.onclick = () => {
            window.focus();
            notice.close();
        };
    } catch {
        // Chrome on Android only has notifications from a service worker.
    }
}
