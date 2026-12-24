import { ref, watch } from 'vue';

/**
 * A key for a dialog of the layout, new each time it opens. A dialog's place
 * among the others is set when it is mounted, and the layout's are mounted
 * before the page's: without this they open behind a card. Mounting them anew
 * puts them in front, and closing can still be animated.
 */
export function useFrontKey(isOpen: () => boolean) {
    const key = ref(0);

    watch(isOpen, (open) => open && key.value++, { flush: 'sync' });

    return key;
}
