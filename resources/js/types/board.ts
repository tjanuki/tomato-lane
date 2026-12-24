export type ColumnKind = 'list' | 'day' | 'done';

export type SubTask = {
    id: number;
    name: string;
    finished: boolean;
};

export type Task = {
    /** Negative while an optimistic create or copy is waiting for the server. */
    id: number;
    name: string;
    description: string | null;
    color: string;
    /** ISO 8601 in UTC, or null when the card is not done. */
    completedAt: string | null;
    /** Finished time entries only, not the running one. */
    secondsSpent: number;
    subTasks: SubTask[];
};

export type Column = {
    id: number;
    name: string;
    kind: ColumnKind;
    wipLimit: number | null;
    tasks: Task[];
};

/** As much of the board as it takes to choose a card. */
export type CardChoices = {
    id: number;
    name: string;
    tasks: Pick<Task, 'id' | 'name'>[];
}[];

export type Tint = {
    bg: string;
    dot: string;
    text: string;
    /** The user's project name for this colour, if any. */
    project: string | null;
    /** The project counts toward the planned hours and the weekly report. */
    isDefault: boolean;
};

export type Palette = Record<string, Tint>;

/** A user's name for one palette colour. */
export type Project = {
    id: number;
    name: string;
    color: string;
    /** Counts toward the planned hours and the weekly report. */
    isDefault: boolean;
};

export type BoardPageProps = {
    board: Column[];
    palette: Palette;
    /** By name. */
    projects: Project[];
    /** Cards completed too long ago to be on the board. */
    olderDone: number;
    defaultColor: string;
    timezone: string;
};

export type DoneGroup = {
    /** YYYY-MM-DD in the user's timezone, or null for cards with no date. */
    key: string | null;
    label: string;
    tasks: Task[];
};
