import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { isStale, saveFinished, saveStarted } from '@/lib/staleVersion';

/** Ids for optimistic records; negative so they never clash with real ones. */
let nextTempId = -1;
export const tempId = () => (nextTempId -= 1000);

/**
 * Quick changes overlap, and their answers may arrive in another order. Inertia
 * then leaves the optimistic props on the page, temporary ids included, because
 * the last answer is not the newest. Load the real props once all are in.
 */
let pending = 0;
let lastStarted = 0;
let newestFinished = 0;
let mixedUp = false;
const changedProps = new Set<string>();

function started(only: string[]): number {
    pending++;
    only.forEach((prop) => changedProps.add(prop));

    return ++lastStarted;
}

function finished(visit: number) {
    mixedUp ||= visit < newestFinished;
    newestFinished = Math.max(newestFinished, visit);

    if (--pending > 0) {
        return;
    }

    // A stale tab reloads as a whole.
    if (mixedUp && !isStale()) {
        router.reload({ only: [...changedProps], showProgress: false });
    }

    mixedUp = false;
    changedProps.clear();
}

/**
 * Update the page props immediately (Inertia's optimistic option) and save in
 * the background. When the request fails, Inertia restores the props and
 * replays any other pending updates.
 */
export function optimisticVisit<Props>(
    route: Parameters<typeof router.visit>[0],
    data: Record<string, unknown>,
    only: string[],
    update: (props: Props) => Partial<Props>,
) {
    const visit = started(only);
    const options: VisitOptions = {
        data: data as VisitOptions['data'],
        preserveScroll: true,
        preserveState: true,
        only,
        showProgress: false,
        optimistic: (props) => update(props as unknown as Props),
        onError: () => {
            toast.error('That change was not saved.');
        },
        onNetworkError: () => {
            toast.error('Could not reach the server. The change was undone.');
        },
        onFinish: () => {
            saveFinished();
            finished(visit);
        },
    };

    saveStarted();
    router.visit(route, options);
}
