<script setup>
import { computed, reactive } from 'vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import { cellText, columnsFor, rowIsLocked } from '@/Utils/forms.js';

/**
 * A form's rows, read-only, one table per function (core / support /
 * strategic), with the columns of the template the form is frozen to. The
 * reviewer can leave a note on a row (`canSuggest`); the owner reads it.
 */
const props = defineProps({
    form: { type: Object, required: true },
    mode: { type: String, default: 'accomplishment' },
    canSuggest: { type: Boolean, default: false },
});

const emit = defineEmits(['suggest']);

// The template's form-level fields (comments have a place of their own).
const headers = computed(() => (props.form.schema.header_fields ?? []).filter((h) => h.field_key !== 'comments'));
const columns = computed(() => columnsFor(props.form.schema.fields, props.mode));
const sections = computed(() => props.form.functions.map((fn) => ({ ...fn, rows: props.form.data[fn.key] ?? [] })));
const weight = (fn) => (fn.weight === null ? '' : ` · ${Math.round(fn.weight * 100)}%`);

const notes = computed(() => props.form.data.suggestions ?? {});
const noteOf = (section, i) => notes.value?.[section]?.[i]?.text ?? '';
const hasNotes = computed(() => Object.values(notes.value ?? {}).some((rows) => Object.keys(rows ?? {}).length));
const showNotes = computed(() => props.canSuggest || hasNotes.value);

const drafts = reactive({});
const draftOf = (section, i) => drafts[`${section}.${i}`] ?? noteOf(section, i);
const setDraft = (section, i, value) => (drafts[`${section}.${i}`] = value);
</script>

<template>
    <div class="space-y-6">
        <dl v-if="headers.length" class="grid gap-x-6 gap-y-3 rounded-md bg-surface-muted p-4 text-sm sm:grid-cols-2">
            <div v-for="h in headers" :key="h.field_key">
                <dt class="text-xs font-medium uppercase tracking-wide text-text-muted">{{ h.label }}</dt>
                <dd class="whitespace-pre-line text-text">{{ cellText(h, form.data) || '—' }}</dd>
            </div>
        </dl>

        <section v-for="section in sections" :key="section.key">
            <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-primary">{{ section.name }}{{ weight(section) }}</h3>

            <p v-if="!section.rows.length" class="rounded-md border border-dashed border-border px-4 py-6 text-center text-sm text-text-muted">
                No {{ section.name.toLowerCase() }} rows.
            </p>

            <div v-else class="overflow-x-auto rounded-md border border-border">
                <table class="min-w-full text-sm">
                    <thead class="bg-surface-muted text-left text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-3 py-2 font-medium">#</th>
                            <th v-for="col in columns" :key="col.field_key" class="px-3 py-2 font-medium">{{ col.label }}</th>
                            <th v-if="showNotes" class="min-w-56 px-3 py-2 font-medium">Reviewer's suggestion</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="(row, i) in section.rows" :key="i" class="align-top">
                            <td class="px-3 py-2 text-text-muted">{{ i + 1 }}</td>
                            <td v-for="col in columns" :key="col.field_key" class="whitespace-pre-line px-3 py-2 text-text">
                                {{ cellText(col, row) }}
                                <span v-if="col === columns[0] && rowIsLocked(row)" class="ml-1 text-xs text-text-muted" title="Cascaded from a higher form">(cascaded)</span>
                            </td>
                            <td v-if="showNotes" class="px-3 py-2">
                                <template v-if="canSuggest">
                                    <textarea
                                        :value="draftOf(section.key, i)"
                                        rows="2"
                                        maxlength="1000"
                                        class="block w-full rounded-md border border-border-strong bg-surface px-2 py-1 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-focus-ring"
                                        :aria-label="`Suggestion for ${section.name} row ${i + 1}`"
                                        @input="setDraft(section.key, i, $event.target.value)"
                                    />
                                    <Button
                                        class="mt-1"
                                        size="sm"
                                        variant="outline"
                                        :disabled="draftOf(section.key, i) === noteOf(section.key, i)"
                                        @click="emit('suggest', { section: section.key, index: i, text: draftOf(section.key, i) })"
                                    >
                                        Save note
                                    </Button>
                                </template>
                                <p v-else class="whitespace-pre-line text-text">{{ noteOf(section.key, i) }}</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
