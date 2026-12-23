<script setup lang="ts">
import { computed, ref } from 'vue';
import { axisTicks } from '@/lib/reports';

export type ChartColumn = {
    key: string;
    label: string;
    /** Names the column in the tooltip. */
    tip: string;
    /** One value for each series. */
    values: number[];
};

/** Columns side by side, one group for each label on the horizontal axis. */
const props = defineProps<{
    columns: ChartColumn[];
    series: { name: string; color: string }[];
    label: string;
    format: (value: number) => string;
}>();

const ticks = computed(() =>
    axisTicks(Math.max(0, ...props.columns.flatMap((c) => c.values))),
);
const top = computed(() => ticks.value[ticks.value.length - 1]);
const percent = (value: number) => `${(value / top.value) * 100}%`;

// Labels thin out so that they do not run into each other.
const every = computed(() => Math.ceil(props.columns.length / 12));

const active = ref<number | null>(null);

function step(by: number) {
    const last = props.columns.length - 1;
    active.value =
        active.value === null
            ? last
            : Math.min(last, Math.max(0, active.value + by));
}

const tooltip = computed(() => {
    const column =
        active.value === null ? undefined : props.columns[active.value];

    if (!column) {
        return null;
    }

    const centre = ((active.value! + 0.5) / props.columns.length) * 100;

    return {
        ...column,
        // Keep the box inside the plot at either end.
        style: { left: `${centre}%`, transform: `translateX(-${centre}%)` },
    };
});

const summary = computed(() =>
    tooltip.value
        ? `${tooltip.value.tip}: ${props.series
              .map(
                  ({ name }, index) =>
                      `${name} ${props.format(tooltip.value!.values[index])}`,
              )
              .join(', ')}`
        : '',
);
</script>

<template>
    <figure>
        <figcaption
            v-if="series.length > 1"
            class="mb-3 flex gap-4 text-xs text-muted-foreground"
        >
            <span
                v-for="item in series"
                :key="item.name"
                class="flex items-center gap-1.5"
            >
                <span
                    class="size-2.5 rounded-[2px]"
                    :style="{ backgroundColor: item.color }"
                />
                {{ item.name }}
            </span>
        </figcaption>

        <div class="flex">
            <div
                class="relative mr-2 h-52 w-8 shrink-0 text-right text-[11px] text-muted-foreground tabular-nums"
                aria-hidden="true"
            >
                <span
                    v-for="tick in ticks"
                    :key="tick"
                    class="absolute right-0 translate-y-1/2 leading-none"
                    :style="{ bottom: percent(tick) }"
                >
                    {{ tick }}
                </span>
            </div>

            <div
                class="relative min-w-0 flex-1 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
                role="group"
                tabindex="0"
                :aria-label="`${label}. Use the arrow keys to read the values.`"
                @keydown.left.prevent="step(-1)"
                @keydown.right.prevent="step(1)"
                @blur="active = null"
                @pointerleave="active = null"
            >
                <span class="sr-only" aria-live="polite">{{ summary }}</span>

                <div class="relative h-52">
                    <div
                        v-for="tick in ticks"
                        :key="tick"
                        class="absolute inset-x-0 border-t border-border"
                        :style="{ bottom: percent(tick) }"
                    />
                    <div class="absolute inset-0 flex">
                        <!-- The whole slot is the target, not just the bar. -->
                        <div
                            v-for="(column, index) in columns"
                            :key="column.key"
                            class="flex h-full min-w-0 flex-1 justify-center"
                            :class="{ 'bg-foreground/5': index === active }"
                            data-test="chart-column"
                            @pointerenter="active = index"
                            @pointerdown="active = index"
                        >
                            <div
                                class="flex h-full w-4/5 items-end justify-center gap-0.5"
                            >
                                <div
                                    v-for="(value, position) in column.values"
                                    :key="position"
                                    class="max-w-6 flex-1 rounded-t"
                                    :style="{
                                        height: percent(value),
                                        backgroundColor: series[position].color,
                                    }"
                                />
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="tooltip"
                        class="pointer-events-none absolute bottom-full z-10 mb-1 w-max rounded-md border bg-popover px-2.5 py-1.5 text-xs text-popover-foreground shadow-md"
                        :style="tooltip.style"
                        aria-hidden="true"
                    >
                        <p class="text-muted-foreground">{{ tooltip.tip }}</p>
                        <p
                            v-for="(item, position) in series"
                            :key="item.name"
                            class="flex items-center gap-1.5"
                        >
                            <span
                                class="h-0.5 w-3"
                                :style="{ backgroundColor: item.color }"
                            />
                            <b class="font-semibold">
                                {{ format(tooltip.values[position]) }}
                            </b>
                            <span class="text-muted-foreground">
                                {{ item.name }}
                            </span>
                        </p>
                    </div>
                </div>

                <div
                    class="mt-1.5 flex h-4 text-[11px] text-muted-foreground"
                    aria-hidden="true"
                >
                    <span
                        v-for="(column, index) in columns"
                        :key="column.key"
                        class="flex min-w-0 flex-1 justify-center whitespace-nowrap"
                    >
                        <template v-if="index % every === 0">
                            {{ column.label }}
                        </template>
                    </span>
                </div>
            </div>
        </div>
    </figure>
</template>
