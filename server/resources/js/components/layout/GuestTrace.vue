<script setup lang="ts">
import { closeToBaseline, curvePath } from '@/lib/strip';

const WIDTH = 480;
const HEIGHT = 60;
const DAY = [3, 2, 2, 3, 2, 4, 7, 12, 21, 30, 36, 39, 37, 33, 38, 35, 29, 22, 17, 13, 10, 8, 6, 4];
const values = [...DAY, ...DAY.map((value) => Math.round(value * 0.9)), ...DAY];
const outline = curvePath(values, 40, WIDTH, HEIGHT - 1, HEIGHT - 6);
</script>

<template>
    <svg class="pen h-32 w-full" :viewBox="`0 0 ${WIDTH} ${HEIGHT}`" preserveAspectRatio="none" aria-hidden="true">
        <path :d="closeToBaseline(outline, HEIGHT)" class="fill-trace-wash" />
        <path :d="outline" class="stroke-trace" fill="none" stroke-width="1.75" vector-effect="non-scaling-stroke" />
    </svg>
</template>
