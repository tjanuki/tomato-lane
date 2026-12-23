<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import TimerDemo from '@/components/welcome/TimerDemo.vue';
import { board, login, register } from '@/routes';

defineProps<{ canRegister: boolean }>();

/** What the app does, told as a day in its own time log. */
const day = [
    {
        time: '8:50 AM',
        title: 'Plan the hours',
        text: 'Give each day its hours. The dashboard shows what is left today, this week and this month.',
    },
    {
        time: '9:00 AM',
        title: 'Start on a card',
        text: 'A pomodoro is 25 minutes on one card. Switch cards halfway and the clock keeps running; each card gets its own share.',
    },
    {
        time: '9:25 AM',
        title: 'Take the break',
        text: 'Five minutes, and every fourth break of the day is fifteen.',
    },
    {
        time: '1:10 PM',
        title: 'Fill in what you missed',
        text: 'Forgot the timer? Add the time by hand or correct it later. Two entries can never cover the same minutes.',
    },
    {
        time: '5:30 PM',
        title: 'Drag it to Done',
        text: 'Finished cards are grouped by day, so yesterday is easy to look up.',
    },
    {
        time: '5:35 PM',
        title: 'Send the hours',
        text: 'Export the hours per day and card as a CSV, for everything or only for the projects you report on.',
    },
];

const primaryClass =
    'inline-flex h-12 items-center rounded-md bg-white px-6 font-semibold text-[#1f1f1f] outline-offset-2 hover:bg-white/90 focus-visible:outline-2 focus-visible:outline-white';
</script>

<template>
    <Head title="A kanban board with a pomodoro timer">
        <meta
            name="description"
            content="Tomato Lane is a kanban board with a pomodoro timer built in. Start 25 minutes on a card and the time is logged to it."
        />
    </Head>

    <div class="min-h-screen bg-background text-foreground">
        <!-- The red ends behind the demo, which hangs over its edge. -->
        <div
            class="bg-linear-to-b from-[#c92a18] from-[calc(100%-9rem)] to-transparent to-[calc(100%-9rem)] dark:from-[#a32113]"
        >
            <div class="mx-auto max-w-6xl px-5 sm:px-8">
                <header class="flex h-20 items-center gap-2.5 text-white">
                    <span
                        class="flex size-9 items-center justify-center rounded-md bg-white"
                    >
                        <AppLogoIcon class="size-7" aria-hidden="true" />
                    </span>
                    <span class="font-semibold">Tomato Lane</span>
                    <Link
                        v-if="!$page.props.auth.user"
                        :href="login()"
                        class="-mr-3 ml-auto rounded-md px-3 py-2 font-medium underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-white"
                    >
                        Log in
                    </Link>
                </header>

                <main>
                    <div class="pt-10 pb-12 text-white sm:pt-16">
                        <h1
                            class="text-[clamp(3rem,9vw,6.5rem)] leading-[0.95] font-semibold tracking-[-0.045em]"
                        >
                            Every card <br />has a timer.
                        </h1>
                        <div
                            class="mt-8 flex flex-col gap-8 lg:flex-row lg:items-end lg:justify-between"
                        >
                            <p class="max-w-[52ch] text-lg leading-relaxed">
                                Tomato Lane is a kanban board with a pomodoro
                                clock built in. Start 25 minutes on a card and
                                the time is logged to it. By Friday, your hours
                                are already added up.
                            </p>
                            <div class="flex shrink-0 flex-wrap gap-2">
                                <Link
                                    v-if="$page.props.auth.user"
                                    :href="board()"
                                    :class="primaryClass"
                                >
                                    Open the board
                                </Link>
                                <Link
                                    v-else-if="canRegister"
                                    :href="register()"
                                    :class="primaryClass"
                                >
                                    Create an account
                                </Link>
                                <Link
                                    v-else
                                    :href="login()"
                                    :class="primaryClass"
                                >
                                    Log in
                                </Link>
                            </div>
                        </div>
                    </div>

                    <TimerDemo />
                </main>
            </div>
        </div>

        <section
            class="mx-auto grid max-w-6xl gap-x-12 gap-y-8 px-5 py-24 sm:px-8 lg:grid-cols-[1fr_2fr]"
        >
            <h2
                class="text-4xl leading-tight font-semibold tracking-[-0.03em] text-balance"
            >
                A day on the board
            </h2>
            <ol class="border-t border-border">
                <li
                    v-for="entry in day"
                    :key="entry.time"
                    class="grid gap-x-8 gap-y-1 border-b border-border py-6 sm:grid-cols-[5.5rem_1fr]"
                >
                    <span
                        class="pt-0.5 text-sm text-muted-foreground tabular-nums"
                    >
                        {{ entry.time }}
                    </span>
                    <div>
                        <h3 class="text-lg font-semibold">{{ entry.title }}</h3>
                        <p
                            class="mt-1 max-w-[60ch] leading-relaxed text-muted-foreground"
                        >
                            {{ entry.text }}
                        </p>
                    </div>
                </li>
            </ol>
        </section>
    </div>
</template>
