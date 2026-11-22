<script setup>
/**
 * A multi-line field styled like TextInput. `maxlength` shows a running count.
 */
defineProps({
    modelValue: { type: String, default: '' },
    id: { type: String, required: true },
    rows: { type: Number, default: 4 },
    maxlength: { type: Number, default: null },
    invalid: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    placeholder: { type: String, default: null },
});

defineEmits(['update:modelValue']);
</script>

<template>
    <div>
        <textarea
            :id="id"
            :value="modelValue"
            :rows="rows"
            :maxlength="maxlength ?? undefined"
            :required="required"
            :disabled="disabled"
            :placeholder="placeholder ?? undefined"
            :aria-invalid="invalid"
            class="block w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-text shadow-xs focus:border-primary focus:outline-none focus:ring-2 focus:ring-focus-ring disabled:cursor-not-allowed disabled:bg-surface-muted disabled:text-text-muted"
            @input="$emit('update:modelValue', $event.target.value)"
        />
        <p v-if="maxlength" class="mt-1 text-right text-xs text-text-muted">{{ modelValue.length }} / {{ maxlength }}</p>
    </div>
</template>
