<script setup>
import { computed } from 'vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';

const props = defineProps({
    status: { type: String, required: true },
    label: { type: String, default: null },
});

const tones = {
    draft: 'neutral',
    cascaded: 'info',
    for_approval: 'warning',
    returned: 'danger',
    approved: 'success',
    completed: 'success',
};

const text = computed(() => props.label ?? props.status.replace(/_/g, ' '));
</script>

<template>
    <Badge :tone="tones[status] ?? 'neutral'">{{ text }}</Badge>
</template>
