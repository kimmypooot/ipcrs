<script setup>
import Badge from '@cscro8/ui/Components/UI/Badge.vue';

defineProps({ kind: { type: String, required: true } });

const tones = { OPCR: 'info', DPCR: 'success', FOPCR: 'neutral', IPCR: 'warning' };
</script>

<template>
    <Badge :tone="tones[kind] ?? 'neutral'">{{ kind }}</Badge>
</template>
