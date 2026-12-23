<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronDown, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ColorMenu from '@/components/board/ColorMenu.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import projectRoutes from '@/routes/projects';
import type { Palette, Project } from '@/types/board';

/** Name the card colours, and say which of them are the work to report. */
const props = defineProps<{ projects: Project[]; palette: Palette }>();

const open = defineModel<boolean>('open', { required: true });

const taken = computed(() => props.projects.map((project) => project.color));
const free = computed(
    () =>
        Object.keys(props.palette).find(
            (color) => !taken.value.includes(color),
        ) ?? null,
);

const newName = ref('');
const picked = ref<string | null>(null);
const newColor = computed(() =>
    picked.value && !taken.value.includes(picked.value)
        ? picked.value
        : free.value,
);
const saving = ref(false);
const deleting = ref<number | null>(null);

watch(open, () => {
    newName.value = '';
    picked.value = null;
    deleting.value = null;
});

function visit(
    route: Parameters<typeof router.visit>[0],
    data: Record<string, string | boolean> = {},
    onSuccess?: () => void,
) {
    router.visit(route, {
        data,
        only: ['board', 'palette', 'projects', 'defaultColor'],
        preserveScroll: true,
        preserveState: true,
        onStart: () => (saving.value = true),
        onFinish: () => (saving.value = false),
        onSuccess,
        onError: (errors) => {
            toast.error(Object.values(errors)[0]);
        },
        onNetworkError: () => {
            toast.error('Could not reach the server.');
        },
    });
}

function update(project: Project, changes: Partial<Project>) {
    const next = { ...project, ...changes };
    visit(projectRoutes.update(project.id), {
        name: next.name,
        color: next.color,
        is_default: next.isDefault,
    });
}

function rename(project: Project, event: Event) {
    const input = event.target as HTMLInputElement;
    const name = input.value.trim();

    if (name === '') {
        input.value = project.name;
    } else if (name !== project.name) {
        update(project, { name });
    }
}

function add() {
    const name = newName.value.trim();

    if (name === '' || newColor.value === null) {
        return;
    }

    visit(
        projectRoutes.store(),
        { name, color: newColor.value, is_default: false },
        () => {
            newName.value = '';
            picked.value = null;
        },
    );
}

const swatchClass =
    'flex h-9 shrink-0 items-center gap-1 rounded-md px-1.5 hover:bg-accent';
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Projects</DialogTitle>
                <DialogDescription>
                    A project is a name for a card color. Default projects are
                    the ones your planned hours and weekly report are about.
                </DialogDescription>
            </DialogHeader>

            <ul class="space-y-1" :aria-busy="saving">
                <li
                    v-for="project in projects"
                    :key="project.id"
                    data-test="project-row"
                >
                    <div class="flex items-center gap-2">
                        <ColorMenu
                            :palette="palette"
                            :selected="project.color"
                            :taken="taken"
                            :label="`Color of ${project.name}`"
                            :class="swatchClass"
                            @pick="(color) => update(project, { color })"
                        >
                            <span
                                class="size-4 rounded-full"
                                :style="{
                                    backgroundColor: palette[project.color].dot,
                                }"
                            />
                            <ChevronDown class="size-3 opacity-60" />
                        </ColorMenu>
                        <Input
                            :model-value="project.name"
                            maxlength="100"
                            :aria-label="`Name of ${project.name}`"
                            class="min-w-0 flex-1"
                            @blur="rename(project, $event)"
                            @keydown.enter="
                                ($event.target as HTMLInputElement).blur()
                            "
                        />
                        <label
                            class="flex shrink-0 items-center gap-1.5 text-sm"
                        >
                            <input
                                type="checkbox"
                                class="size-4 accent-primary"
                                :checked="project.isDefault"
                                @change="
                                    update(project, {
                                        isDefault: !project.isDefault,
                                    })
                                "
                            />
                            Default
                        </label>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="shrink-0"
                            :aria-label="`Delete ${project.name}`"
                            :title="`Delete ${project.name}`"
                            @click="deleting = project.id"
                        >
                            <Trash2 />
                        </Button>
                    </div>
                    <div
                        v-if="deleting === project.id"
                        class="my-2 flex items-center gap-2 rounded-md bg-muted px-3 py-2 text-sm"
                    >
                        <span class="flex-1">
                            Delete this project? Its cards stay and keep their
                            color.
                        </span>
                        <Button
                            variant="outline"
                            size="sm"
                            @click="deleting = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            variant="destructive"
                            size="sm"
                            @click="visit(projectRoutes.destroy(project.id))"
                        >
                            Delete
                        </Button>
                    </div>
                </li>
                <li
                    v-if="projects.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No projects yet.
                </li>
            </ul>

            <form
                v-if="newColor"
                class="flex items-center gap-2 border-t pt-4"
                @submit.prevent="add"
            >
                <ColorMenu
                    :palette="palette"
                    :selected="newColor"
                    :taken="taken"
                    label="Color of the new project"
                    :class="swatchClass"
                    @pick="(color) => (picked = color)"
                >
                    <span
                        class="size-4 rounded-full"
                        :style="{ backgroundColor: palette[newColor].dot }"
                    />
                    <ChevronDown class="size-3 opacity-60" />
                </ColorMenu>
                <Input
                    v-model="newName"
                    maxlength="100"
                    placeholder="New project"
                    aria-label="Name of the new project"
                    class="min-w-0 flex-1"
                />
                <Button
                    type="submit"
                    :disabled="saving || newName.trim() === ''"
                >
                    <Plus /> Add
                </Button>
            </form>
            <p v-else class="border-t pt-4 text-sm text-muted-foreground">
                Every color has a project.
            </p>
        </DialogContent>
    </Dialog>
</template>
