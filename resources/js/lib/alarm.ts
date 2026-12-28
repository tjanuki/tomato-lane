/**
 * Calls back at a moment, on time. Browsers let a page in the background look
 * at its own timers only once a minute, but not a worker at its timers.
 */
export type Alarm = {
    /** Milliseconds from now; null for no alarm. Replaces the one before. */
    set: (delay: number | null) => void;
    destroy: () => void;
};

const source = `
let timer;
onmessage = ({ data }) => {
    clearTimeout(timer);
    if (data !== null) timer = setTimeout(() => postMessage(null), data);
};`;

export function createAlarm(ring: () => void): Alarm {
    // From a blob: a worker cannot be loaded from Vite's own origin.
    const url = URL.createObjectURL(
        new Blob([source], { type: 'text/javascript' }),
    );
    const worker = new Worker(url);
    worker.onmessage = ring;

    return {
        set: (delay) => worker.postMessage(delay),
        destroy: () => {
            worker.terminate();
            URL.revokeObjectURL(url);
        },
    };
}
