<script setup>
import { computed } from 'vue';

/**
 * A single progress bar with an optional label and the figure beside it.
 */
const props = defineProps({
    value: { type: Number, required: true },
    max: { type: Number, default: 100 },
    label: { type: String, default: null },
    tone: { type: String, default: 'primary', validator: (v) => ['primary', 'success', 'warning', 'danger', 'info'].includes(v) },
    showValue: { type: Boolean, default: true },
});

const percent = computed(() => (props.max > 0 ? Math.min(100, Math.max(0, Math.round((props.value / props.max) * 100))) : 0));
const bars = { primary: 'bg-primary', success: 'bg-success', warning: 'bg-warning', danger: 'bg-danger', info: 'bg-csc-blue-light' };
</script>

<template>
    <div>
        <div v-if="label || showValue" class="mb-1 flex items-baseline justify-between gap-2 text-xs">
            <span class="text-text-muted">{{ label }}</span>
            <span v-if="showValue" class="font-medium text-text">{{ percent }}%</span>
        </div>
        <div
            class="h-2 overflow-hidden rounded-full bg-surface-muted"
            role="progressbar"
            :aria-valuenow="percent"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-label="label ?? 'Progress'"
        >
            <div class="h-full rounded-full transition-all duration-500 motion-reduce:transition-none" :class="bars[tone]" :style="{ width: `${percent}%` }" />
        </div>
    </div>
</template>
