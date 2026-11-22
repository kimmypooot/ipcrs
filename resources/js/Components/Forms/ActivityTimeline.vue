<script setup>
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import { formatWhen } from '@/Utils/datetime.js';

/**
 * What happened to a form, newest first, with an icon and colour for each kind of step.
 * `events` is [{ event, actor, at }].
 */
defineProps({ events: { type: Array, required: true } });

const look = (event) => {
    const e = event.toLowerCase();

    if (e.includes('returned')) return { icon: 'exclamation', chip: 'bg-danger-bg text-danger' };
    if (e.includes('approved') || e.includes('completed')) return { icon: 'checkCircle', chip: 'bg-success-bg text-success' };
    if (e.includes('submitted')) return { icon: 'upload', chip: 'bg-warning-bg text-warning' };
    if (e.includes('cascaded')) return { icon: 'users', chip: 'bg-info-bg text-info' };

    return { icon: 'clock', chip: 'bg-surface-muted text-text-muted' };
};
</script>

<template>
    <ol class="relative space-y-4">
        <li v-for="(e, i) in events" :key="i" class="relative flex gap-3">
            <span v-if="i < events.length - 1" class="absolute left-4 top-8 -bottom-4 w-px bg-border" aria-hidden="true" />
            <span class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full" :class="look(e.event).chip" aria-hidden="true">
                <Icon :name="look(e.event).icon" size="sm" />
            </span>
            <div class="min-w-0 pt-0.5 text-sm">
                <p class="font-medium capitalize text-text">{{ e.event }}</p>
                <p class="text-xs text-text-muted">{{ e.actor ?? 'System' }} · {{ formatWhen(e.at) }}</p>
            </div>
        </li>
    </ol>
</template>
