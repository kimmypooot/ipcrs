<script setup>
/**
 * One-click filter chips with a count on each; the chosen one is filled.
 * `options` is [{ value, label, count? }]; an empty value is "all".
 */
defineProps({
    modelValue: { type: String, default: '' },
    options: { type: Array, required: true },
    label: { type: String, required: true },
});

defineEmits(['update:modelValue']);
</script>

<template>
    <div role="group" :aria-label="label" class="flex flex-wrap gap-2">
        <button
            v-for="o in options"
            :key="o.value"
            type="button"
            class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
            :class="modelValue === o.value ? 'border-primary bg-primary text-white' : 'border-border-strong bg-surface text-text hover:bg-info-bg/60'"
            :aria-pressed="modelValue === o.value"
            @click="$emit('update:modelValue', o.value)"
        >
            {{ o.label }}
            <span v-if="o.count !== undefined" class="rounded-full px-1.5 text-xs" :class="modelValue === o.value ? 'bg-white/20' : 'bg-surface-muted text-text-muted'">{{ o.count }}</span>
        </button>
    </div>
</template>
