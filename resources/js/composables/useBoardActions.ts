import {
    appendTask,
    copyTask,
    edgeOrder,
    findTask,
    moveTaskRight,
    placeTask,
    removeTask,
    setSubTaskFinished,
} from '@/lib/board';
import { optimisticVisit, tempId } from '@/lib/optimisticVisit';
import tasks from '@/routes/tasks';
import subtasks from '@/routes/subtasks';
import type { Column } from '@/types/board';

type BoardProps = { board: Column[]; defaultColor: string; timezone: string };

/** Every board action shows at once and saves in the background. */
export function useBoardActions() {
    const visit = (
        route: Parameters<typeof optimisticVisit>[0],
        data: Record<string, unknown>,
        update: (props: BoardProps) => Column[],
        only = ['board'],
    ) =>
        optimisticVisit<BoardProps>(route, data, only, (props) => ({
            board: update(props),
        }));

    const moveTask = (taskId: number, columnId: number, orderedIds: number[]) =>
        visit(
            tasks.move(taskId),
            { column_id: columnId, ordered_ids: orderedIds },
            (props) =>
                placeTask(
                    props.board,
                    taskId,
                    columnId,
                    orderedIds,
                    new Date(),
                ),
        );

    return {
        moveTask,

        createTask(columnId: number, name: string, color: string) {
            visit(
                tasks.store(),
                { column_id: columnId, name, color },
                (props) =>
                    appendTask(props.board, columnId, {
                        id: tempId(),
                        name,
                        color,
                        secondsSpent: 0,
                        completedAt:
                            props.board.find((c) => c.id === columnId)?.kind ===
                            'done'
                                ? new Date().toISOString()
                                : null,
                        subTasks: [],
                    }),
            );
        },

        moveToEdge(board: Column[], taskId: number, edge: 'top' | 'bottom') {
            const location = findTask(board, taskId);

            if (location) {
                moveTask(
                    taskId,
                    location.column.id,
                    edgeOrder(location.column, taskId, edge),
                );
            }
        },

        moveTaskRight(taskId: number) {
            visit(tasks.moveRight(taskId), {}, (props) =>
                moveTaskRight(props.board, taskId, new Date(), props.timezone),
            );
        },

        copyTask(taskId: number) {
            visit(tasks.copy(taskId), {}, (props) =>
                copyTask(props.board, taskId, tempId()),
            );
        },

        deleteTask(taskId: number) {
            // Deleting the card being timed also stops the timer.
            visit(
                tasks.destroy(taskId),
                {},
                (props) => removeTask(props.board, taskId),
                ['board', 'timer'],
            );
        },

        setSubTaskFinished(subTaskId: number, finished: boolean) {
            visit(subtasks.update(subTaskId), { finished }, (props) =>
                setSubTaskFinished(props.board, subTaskId, finished),
            );
        },
    };
}
