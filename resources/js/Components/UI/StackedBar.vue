<script setup>
import { computed } from 'vue';

/**
 * A bar split into segments with a legend underneath: how many of a thing are
 * in each state. `segments` is [{ label, value, color }] where color is a
 * Tailwind background class.
 */
const props = defineProps({
    segments: { type: Array, required: true },
    emptyText: { type: String, default: 'Nothing yet' },
});

const total = computed(() => props.segments.reduce((sum, s) => sum + s.value, 0));
const shown = computed(() => props.segments.filter((s) => s.value > 0));
</script>

<template>
    <div>
        <div v-if="total" class="flex h-3 overflow-hidden rounded-full bg-surface-muted" role="img" :aria-label="shown.map((s) => `${s.label}: ${s.value}`).join(', ')">
            <div v-for="s in shown" :key="s.label" :class="s.color" :style="{ width: `${(s.value / total) * 100}%` }" :title="`${s.label}: ${s.value}`" />
        </div>
        <p v-else class="text-sm text-text-muted">{{ emptyText }}</p>

        <ul v-if="total" class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-text-muted">
            <li v-for="s in shown" :key="s.label" class="inline-flex items-center gap-1.5">
                <span class="h-2 w-2 rounded-full" :class="s.color" aria-hidden="true" />
                {{ s.label }} <span class="font-medium text-text">{{ s.value }}</span>
            </li>
        </ul>
    </div>
</template>
