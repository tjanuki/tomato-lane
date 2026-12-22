import { router } from '@inertiajs/vue3';

/**
 * After a deploy, an open tab still runs the old code. The server saves what
 * the tab sends, but answers with 409 instead of the new props. Inertia ignores
 * that answer for background visits, which all optimistic ones are, so the
 * change would vanish from the screen although it was saved. Reload instead,
 * once every save is through.
 */
let stale = false;
let saving = 0;

/** Watch for the server moving on to a new version. Returns the undo. */
export function watchVersion(): () => void {
    return router.on('location', (event) => {
        stale ||= event.detail.versionChange;
    });
}

export const isStale = () => stale;

export function saveStarted() {
    saving++;
}

export function saveFinished() {
    saving--;

    if (stale && saving === 0) {
        window.location.reload();
    }
}
