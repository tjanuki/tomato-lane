import { onBeforeUnmount, onMounted, ref } from 'vue';
import { isStale, watchVersion } from '@/lib/staleVersion';

const KEY = 'reopen-card';

/** The id of the open card, kept when a new version reloads the page. */
export function useOpenCard() {
    const taskId = ref<number | null>(null);
    let unwatch: (() => void) | undefined;

    const remember = () => {
        if (isStale() && taskId.value !== null) {
            sessionStorage.setItem(KEY, String(taskId.value));
        }
    };

    onMounted(() => {
        const reopen = sessionStorage.getItem(KEY);
        sessionStorage.removeItem(KEY);

        if (reopen) {
            taskId.value = Number(reopen);
        }

        unwatch = watchVersion();
        window.addEventListener('pagehide', remember);
    });
    onBeforeUnmount(() => {
        unwatch?.();
        window.removeEventListener('pagehide', remember);
    });

    return taskId;
}
