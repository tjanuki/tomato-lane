<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 108 108"
        :class="className"
        v-bind="$attrs"
    >
        <path
            fill="#e3321f"
            d="M54 16C78.9 16 99.5 36.4 99.5 61.3C99.5 84.9 77.3 107.1 54 107.1C30.7 107.1 8.5 84.9 8.5 61.3C8.5 36.4 29.1 16 54 16Z"
        />
        <!-- 25 minutes of a clock face: one pomodoro. -->
        <path fill="#fff" d="M54 60.9V25.9A35 35 0 0 1 71.5 91.2Z" />
        <path
            fill="#2f9148"
            d="M51.3 1.2Q54 0.8 56.7 1.2Q58.1 1.4 58.1 2.9L57.7 11.3C66.3 8.5 73.2 9.3 79.2 18.2Q73.4 17.1 67.9 17.3C71.2 20.1 72.6 23.4 72.7 27.2L59.5 19.9Q57.7 24.9 54 28.4Q50.3 24.9 48.5 19.9L35.3 27.2C35.4 23.4 36.8 20.1 40.1 17.3Q34.6 17.1 28.8 18.2C34.8 9.3 41.7 8.5 50.3 11.3L49.9 2.9Q49.9 1.4 51.3 1.2Z"
        />
    </svg>
</template>
