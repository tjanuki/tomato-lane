import Sortable from 'sortablejs';
import type { Ref } from 'vue';
import { onBeforeUnmount, onMounted } from 'vue';

type OnDrop = (taskId: number, columnId: number, orderedIds: number[]) => void;

/** Puts a dropped card back where Vue left it; see settleDrop(). */
let undoDrop: (() => void) | null = null;

/**
 * Undo Sortable's DOM move. The page must call this right before it
 * re-renders: any earlier and the card flashes in its old place, because
 * Inertia applies optimistic props a moment after the drop.
 */
export function settleDrop() {
    undoDrop?.();
    undoDrop = null;
}

/** Releasing the pointer over a card also clicks it, which would open it. */
function ignoreClickFromDrop() {
    const ignore = (event: MouseEvent) => event.stopPropagation();

    document.addEventListener('click', ignore, true);
    setTimeout(() => document.removeEventListener('click', ignore, true));
}

/** The date header of the group a dragged card would join, if any. */
let highlighted: HTMLElement | null = null;

function highlight(heading: HTMLElement | null) {
    highlighted?.removeAttribute('data-drop-target');
    heading?.setAttribute('data-drop-target', '');
    highlighted = heading;
}

function headingAbove(card: HTMLElement): HTMLElement | null {
    let node = card.previousElementSibling;

    while (node && !node.matches('[data-group-heading]')) {
        node = node.previousElementSibling;
    }

    return node as HTMLElement | null;
}

/**
 * Drag cards within and between columns.
 *
 * SortableJS moves DOM nodes itself, which would fight Vue's rendering. So on
 * drop we read the new order and hand it to onDrop, then settleDrop() puts the
 * node back where Vue left it just before Vue renders the optimistic props.
 *
 * The look is KanbanFlow's: a translucent copy follows the pointer, an empty
 * slot marks the landing place, and the other cards jump rather than slide.
 * The styles for both classes are in app.css.
 */
export function useTaskSortable(list: Ref<HTMLElement | null>, onDrop: OnDrop) {
    let sortable: Sortable | null = null;
    let nextSibling: Node | null = null;
    let ownHeading: HTMLElement | null = null;

    const taskIds = (el: HTMLElement) =>
        Array.from(el.querySelectorAll<HTMLElement>(':scope > [data-task-id]'))
            .map((node) => Number(node.dataset.taskId))
            .filter((id) => id > 0);

    onMounted(() => {
        if (!list.value) {
            return;
        }

        sortable = Sortable.create(list.value, {
            group: 'tasks',
            draggable: '[data-task-id]',
            // Cards still waiting for the server cannot be dragged yet.
            filter: '[data-pending], input, button',
            preventOnFilter: false,
            // Draw the dragged card ourselves; the browser's own drag image
            // cannot be styled.
            forceFallback: true,
            fallbackOnBody: true,
            fallbackTolerance: 3,
            fallbackClass: 'task-drag-copy',
            ghostClass: 'task-drop-slot',
            // Swap when the pointer passes the middle of a card.
            invertSwap: true,
            animation: 0,
            delay: 150,
            delayOnTouchOnly: true,
            onStart(event) {
                settleDrop();
                nextSibling = event.item.nextSibling;
                ownHeading = headingAbove(event.item);
                highlight(ownHeading);
                document.body.classList.add('is-dragging-task');
            },
            // Runs on the list the card is now over. A card keeps its date
            // within Done, and gets today's when it comes from elsewhere.
            onChange({ from, to }) {
                highlight(
                    from === to
                        ? ownHeading
                        : to.querySelector<HTMLElement>('[data-today]'),
                );
            },
            onEnd(event) {
                const { from, to, item } = event;
                const moved = from !== to || event.oldIndex !== event.newIndex;
                highlight(null);
                document.body.classList.remove('is-dragging-task');
                ignoreClickFromDrop();

                if (moved) {
                    const next = nextSibling;
                    undoDrop = () => from.insertBefore(item, next);

                    onDrop(
                        Number(item.dataset.taskId),
                        Number(to.dataset.columnId),
                        taskIds(to),
                    );
                }
            },
        });
    });

    onBeforeUnmount(() => sortable?.destroy());
}
