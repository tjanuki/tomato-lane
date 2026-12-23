import {
    addSubTask,
    appendTask,
    copyTask,
    edgeOrder,
    findTask,
    moveTaskRight,
    placeTask,
    removeSubTask,
    removeTask,
    reorderColumns,
    setSubTaskFinished,
    updateTask,
} from '@/lib/board';
import type { TaskChanges } from '@/lib/board';
import { optimisticVisit, tempId } from '@/lib/optimisticVisit';
import columns from '@/routes/columns';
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
                        description: null,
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

        updateTask(taskId: number, changes: TaskChanges) {
            visit(tasks.update(taskId), changes, (props) =>
                updateTask(props.board, taskId, changes),
            );
        },

        addSubTask(taskId: number, name: string) {
            const id = tempId();
            visit(subtasks.store(taskId), { name }, (props) =>
                addSubTask(props.board, taskId, { id, name, finished: false }),
            );
        },

        deleteSubTask(subTaskId: number) {
            visit(subtasks.destroy(subTaskId), {}, (props) =>
                removeSubTask(props.board, subTaskId),
            );
        },

        addColumn(name: string) {
            const id = tempId();
            visit(columns.store(), { name }, (props) => [
                ...props.board,
                { id, name, kind: 'list', wipLimit: null, tasks: [] },
            ]);
        },

        updateColumn(columnId: number, name: string, wipLimit: number | null) {
            visit(
                columns.update(columnId),
                { name, wip_limit: wipLimit },
                (props) =>
                    props.board.map((column) =>
                        column.id === columnId
                            ? { ...column, name, wipLimit }
                            : column,
                    ),
            );
        },

        reorderColumns(orderedIds: number[]) {
            visit(columns.reorder(), { ordered_ids: orderedIds }, (props) =>
                reorderColumns(props.board, orderedIds),
            );
        },

        deleteColumn(columnId: number) {
            visit(columns.destroy(columnId), {}, (props) =>
                props.board.filter((column) => column.id !== columnId),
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
