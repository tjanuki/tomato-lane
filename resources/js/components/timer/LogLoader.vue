<template>
    <div
        class="flex h-7 items-end justify-center gap-[3px] text-current opacity-40"
        role="status"
        aria-label="Loading"
    >
        <span
            v-for="delay in [0, 150, 300]"
            :key="delay"
            class="h-full w-1.5 origin-bottom animate-[log-bar_0.9s_ease-in-out_infinite] bg-current"
            :style="{ animationDelay: `${delay}ms` }"
        />
    </div>
</template>

<style>
@keyframes log-bar {
    0%,
    100% {
        transform: scaleY(0.15);
    }

    50% {
        transform: scaleY(1);
    }
}
</style>
