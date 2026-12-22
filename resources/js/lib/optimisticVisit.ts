import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { saveFinished, saveStarted } from '@/lib/staleVersion';

/** Ids for optimistic records; negative so they never clash with real ones. */
let nextTempId = -1;
export const tempId = () => (nextTempId -= 1000);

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
        onFinish: saveFinished,
    };

    saveStarted();
    router.visit(route, options);
}
