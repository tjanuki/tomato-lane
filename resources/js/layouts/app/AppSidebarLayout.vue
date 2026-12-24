<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import TimeEntryDialogs from '@/components/timer/TimeEntryDialogs.vue';
import TimerLogDialog from '@/components/timer/TimerLogDialog.vue';
import TimerPill from '@/components/timer/TimerPill.vue';
import { Toaster } from '@/components/ui/sonner';
import { provideTimeLog } from '@/composables/useTimeLog';
import { provideTimer } from '@/composables/useTimer';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

// Here and not in the pages, so that the clock runs on from page to page.
const timer = provideTimer();
provideTimeLog();

const page = usePage();
const palette = computed(() => page.props.palette);
const title = computed(() => props.breadcrumbs.at(-1)?.title ?? '');
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <!-- A page with data-fill-window scrolls inside itself: it gets the
             height of the window, less the margin of the sidebar's inset. -->
        <AppContent
            variant="sidebar"
            class="min-w-0 overflow-x-clip has-[[data-fill-window]]:h-svh md:has-[[data-fill-window]]:h-[calc(100svh-1rem)]"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs">
                <TimerPill
                    v-if="palette"
                    :timer="timer"
                    :palette="palette"
                    :title="title"
                />
            </AppSidebarHeader>
            <slot />
        </AppContent>
        <template v-if="palette">
            <TimerLogDialog
                :timer="timer"
                :palette="palette"
                :utc-offset="timer.utcOffset"
            />
            <TimeEntryDialogs :utc-offset="timer.utcOffset" />
        </template>
        <Toaster />
    </AppShell>
</template>
