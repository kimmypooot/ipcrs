<script setup>
defineProps({ kind: { type: String, required: true } });

// The same four colours the legacy template manager used.
const colors = {
    OPCR: 'bg-blue-100 text-blue-800 ring-blue-200',
    DPCR: 'bg-emerald-100 text-emerald-800 ring-emerald-200',
    FOPCR: 'bg-violet-100 text-violet-800 ring-violet-200',
    IPCR: 'bg-amber-100 text-amber-800 ring-amber-200',
};
</script>

<template>
    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold ring-1 ring-inset" :class="colors[kind] ?? 'bg-surface-muted text-text-muted ring-border'">{{ kind }}</span>
</template>
