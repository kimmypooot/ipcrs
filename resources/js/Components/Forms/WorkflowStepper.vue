<script setup>
import { computed } from 'vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';

/**
 * Where a form is on its way: the steps of its kind, the ones done, the one it is at, and a returned
 * form marked where it was sent back. An IPCR follows the SPMS (CSC MC No. 06, s. 2012): targets
 * prepared by the supervisor, the employee's commitment, the Head of Office's approval; then after
 * the period the supervisor's rating, the discussion with the employee, and the final rating.
 */
const props = defineProps({
    kind: { type: String, required: true },
    status: { type: String, required: true },
    accomplishment: { type: String, default: 'draft' },
    committed: { type: Boolean, default: false },
    discussed: { type: Boolean, default: false },
});

const flows = {
    OPCR: [
        { key: 'draft', label: 'Drafting' },
        { key: 'cascaded', label: 'Cascaded' },
        { key: 'completed', label: 'Completed' },
    ],
    DPCR: [
        { key: 'draft', label: 'Drafting' },
        { key: 'cascaded', label: 'Cascaded' },
        { key: 'for_approval', label: 'For approval' },
        { key: 'approved', label: 'Approved' },
        { key: 'completed', label: 'Completed' },
    ],
    IPCR: [
        { key: 'draft', label: 'Targets prepared' },
        { key: 'committed', label: 'Employee commits' },
        { key: 'for_approval', label: 'Head of Office approval' },
        { key: 'approved', label: 'Plan approved' },
        { key: 'discussed', label: 'Rated and discussed' },
        { key: 'acc_for_approval', label: 'Final rating approval' },
        { key: 'acc_approved', label: 'Final rating approved' },
    ],
};
flows.FOPCR = flows.DPCR;

const steps = computed(() => flows[props.kind] ?? flows.IPCR);

// The step the form is at. A returned form sits at the step it was sent back to.
const current = computed(() => {
    if (props.kind === 'IPCR') {
        if (props.status === 'approved') {
            if (props.accomplishment === 'approved') return 'acc_approved';
            if (props.accomplishment === 'for_approval') return 'acc_for_approval';
            return props.discussed ? 'discussed' : 'approved';
        }

        if (props.status === 'draft' || props.status === 'returned') return props.committed ? 'committed' : 'draft';
    }

    return props.status === 'returned' ? 'draft' : props.status;
});

const index = computed(() => Math.max(0, steps.value.findIndex((s) => s.key === current.value)));
const returned = computed(() => props.status === 'returned' || (props.kind === 'IPCR' && props.accomplishment === 'returned'));
const done = computed(() => current.value === steps.value.at(-1).key);
</script>

<template>
    <ol class="flex flex-wrap items-start gap-y-3" aria-label="Progress of this form">
        <li v-for="(step, i) in steps" :key="step.key" class="flex min-w-0 flex-1 basis-24 flex-col items-center text-center" :aria-current="i === index ? 'step' : undefined">
            <div class="flex w-full items-center">
                <span class="h-0.5 flex-1" :class="i === 0 ? 'bg-transparent' : i <= index ? 'bg-primary' : 'bg-border'" aria-hidden="true" />
                <span
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border-2 text-xs font-semibold"
                    :class="[
                        i < index || (done && i === index) ? 'border-primary bg-primary text-white' : '',
                        i === index && !done ? (returned ? 'border-danger bg-danger-bg text-danger' : 'border-primary bg-surface text-primary') : '',
                        i > index ? 'border-border bg-surface text-text-muted' : '',
                    ]"
                >
                    <Icon v-if="i < index || (done && i === index)" name="check" size="sm" />
                    <Icon v-else-if="i === index && returned" name="exclamation" size="sm" />
                    <template v-else>{{ i + 1 }}</template>
                </span>
                <span class="h-0.5 flex-1" :class="i === steps.length - 1 ? 'bg-transparent' : i < index ? 'bg-primary' : 'bg-border'" aria-hidden="true" />
            </div>
            <span class="mt-1.5 px-1 text-xs leading-tight" :class="i === index ? 'font-semibold text-text' : 'text-text-muted'">
                {{ step.label }}
                <span v-if="i === index && returned" class="block text-danger">Returned</span>
            </span>
        </li>
    </ol>
</template>
