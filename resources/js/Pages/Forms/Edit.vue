<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import ProgressBar from '@cscro8/ui/Components/UI/ProgressBar.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import PersonPicker from '@/Components/Forms/PersonPicker.vue';
import FormStatusBadge from '@/Components/Forms/FormStatusBadge.vue';
import { columnsFor, editableIn, emptyRow, isTargetColumn, rowIsLocked } from '@/Utils/forms.js';

/**
 * The form editor: one table per function, one column per template field. Two
 * views of the same form: the targets agreed at the start of the period, and
 * the accomplishments and ratings entered at its end. The server keeps the
 * columns a cascade locked and works out the calculated ratings; what is
 * shown here as read-only is only a convenience.
 */
const props = defineProps({ form: { type: Object, required: true } });

// Once the plan is approved, only accomplishments can be entered: the targets are frozen, rows are fixed.
const accomplishmentOnly = computed(() => !props.form.can.update && props.form.accomplishment.can.editAccomplishment);
const mode = ref(accomplishmentOnly.value || props.form.status === 'returned' ? 'accomplishment' : 'target');
const lockedHere = (col) => accomplishmentOnly.value && isTargetColumn(col) && !!col.entry_type;
const editable = (col) => editableIn(col, mode.value) && !lockedHere(col);
const names = reactive({ ...props.form.people });
const saving = ref(false);

const headerFields = computed(() => (props.form.schema.header_fields ?? []).filter((h) => h.field_key !== 'comments'));

const data = reactive(
    Object.fromEntries([
        ...props.form.functions.map((fn) => [fn.key, JSON.parse(JSON.stringify(props.form.data[fn.key] ?? []))]),
        ...(props.form.schema.header_fields ?? []).filter((h) => h.field_key !== 'comments').map((h) => [h.field_key, props.form.data[h.field_key] ?? '']),
        ['comments', props.form.data.comments ?? ''],
    ]),
);

const meta = reactive({
    supervisor_user_id: props.form.supervisor_user_id,
    agency_head_user_id: props.form.agency_head_user_id,
    office_head_user_id: props.form.office_head_user_id,
});
const labels = reactive({
    supervisor: props.form.supervisor?.name ?? '',
    agency_head: props.form.agency_head?.name ?? '',
    office_head: props.form.office_head?.name ?? '',
});

const suggestions = computed(() =>
    props.form.functions.flatMap((fn) =>
        Object.entries(props.form.data.suggestions?.[fn.key] ?? {}).map(([index, note]) => ({ section: fn.key, name: fn.name, index: Number(index), text: note.text })),
    ),
);

const fields = computed(() => props.form.schema.fields);
const columns = computed(() => columnsFor(fields.value, mode.value));
const cascades = computed(() => props.form.kind !== 'IPCR');

const addRow = (key) => data[key].push({ ...emptyRow(fields.value), ...(cascades.value ? { cascade_users: [] } : {}) });
const removeRow = (key, i) => data[key].splice(i, 1);

const pickMeta = (name, person) => {
    meta[`${name}_user_id`] = person.id;
    labels[name] = person.name;
};

const assign = (row, person) => {
    row.cascade_users = [...new Set([...(row.cascade_users ?? []), person.id])];
    names[person.id] = person.name;
};
const unassign = (row, id) => (row.cascade_users = row.cascade_users.filter((x) => x !== id));

const save = (then) => {
    saving.value = true;
    const url = accomplishmentOnly.value ? `/forms/${props.form.id}/accomplishment` : `/forms/${props.form.id}`;
    const body = accomplishmentOnly.value ? { data: JSON.parse(JSON.stringify(data)) } : { data: JSON.parse(JSON.stringify(data)), ...meta };

    router.put(url, body, {
        preserveScroll: true,
        onSuccess: () => {
            markSaved();
            then?.();
        },
        onFinish: () => (saving.value = false),
    });
};

// --- Unsaved changes, completeness, Ctrl+S ---------------------------------------------
const crumbs = [{ label: 'Dashboard', href: '/dashboard' }, { label: 'Forms', href: '/forms/mine' }, { label: `${props.form.kind} #${props.form.id}`, href: `/forms/${props.form.id}` }, { label: 'Edit' }];
const stamp = () => JSON.stringify({ data, meta });
const snapshot = ref(stamp());
const dirty = computed(() => stamp() !== snapshot.value);
const savedAt = ref('');
const markSaved = () => {
    snapshot.value = stamp();
    savedAt.value = new Date().toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' });
};

// Required columns that have a value, over every row, in what can be edited now.
const completeness = computed(() => {
    const required = columns.value.filter((c) => c.required && c.data_type !== 'field_group' && editable(c));
    let total = 0;
    let done = 0;

    props.form.functions.forEach((fn) => {
        data[fn.key].forEach((row) => {
            required.forEach((c) => {
                total++;
                const v = row[c.field_key];

                if (v !== '' && v !== null && v !== undefined && !(Array.isArray(v) && !v.length)) done++;
            });
        });
    });

    return { total, done };
});

const onKeydown = (event) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        event.preventDefault();
        if (dirty.value && !saving.value) save();
    }
};
const warnOnUnload = (event) => {
    if (dirty.value && !saving.value) event.preventDefault();
};
let removeBefore;

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
    window.addEventListener('beforeunload', warnOnUnload);
    // Leaving through the app's own links: the same warning.
    removeBefore = router.on('before', (event) => {
        if (dirty.value && !saving.value && event.detail.visit.method === 'get' && !window.confirm('You have unsaved changes. Leave without saving?')) {
            event.preventDefault();
        }
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    window.removeEventListener('beforeunload', warnOnUnload);
    removeBefore?.();
});

const saveAndSubmit = () => save(() => router.post(`/forms/${props.form.id}/submit`));
const saveAndSubmitAccomplishments = () => save(() => router.post(`/forms/${props.form.id}/accomplishment/submit`));
const inputClass = 'block w-full rounded-md border border-border-strong bg-surface px-2 py-1 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-focus-ring disabled:bg-surface-muted disabled:text-text-muted';
</script>

<template>
    <Head :title="`Edit ${form.kind}`" />

    <StaffLayout>
        <PageHeader :breadcrumbs="crumbs" :title="`${form.kind} · ${form.period_name}`" :description="form.kind_label">
        </PageHeader>

        <div class="sticky top-16 z-20 -mx-4 mb-4 border-b border-border bg-surface/95 px-4 py-3 backdrop-blur sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <FormStatusBadge :status="form.status" :label="form.status_label" />
                <span class="inline-flex items-center gap-1.5 text-sm" :class="dirty ? 'text-warning' : 'text-text-muted'" role="status" aria-live="polite">
                    <span class="h-2 w-2 rounded-full" :class="dirty ? 'bg-warning' : 'bg-success'" aria-hidden="true" />
                    {{ saving ? 'Saving…' : dirty ? 'Unsaved changes' : savedAt ? `Saved ${savedAt}` : 'No changes yet' }}
                </span>
                <div v-if="completeness.total" class="w-44">
                    <ProgressBar :value="completeness.done" :max="completeness.total" :label="`Required: ${completeness.done} of ${completeness.total}`" show-label :tone="completeness.done === completeness.total ? 'success' : 'primary'" />
                </div>
                <div class="ml-auto flex flex-wrap items-center gap-2">
                    <Button variant="outline" :href="`/forms/${form.id}`">Back</Button>
                    <Button variant="secondary" :disabled="saving || !dirty" @click="save()">Save <span class="ml-1 hidden text-xs opacity-70 sm:inline">Ctrl+S</span></Button>
                    <Button v-if="form.can.submit" :disabled="saving" @click="saveAndSubmit">Save and submit</Button>
                    <Button v-if="form.accomplishment.can.submitAccomplishment" :disabled="saving" @click="saveAndSubmitAccomplishments">Save and submit accomplishments</Button>
                </div>
            </div>
        </div>

        <Alert v-if="form.status === 'returned' && form.return" tone="danger" class="mb-4">
            <strong>Returned for revision:</strong> {{ form.return.reason }}
        </Alert>

        <Alert v-if="accomplishmentOnly && form.accomplishment.status === 'returned' && form.accomplishment.return" tone="danger" class="mb-4">
            <strong>Accomplishments returned for revision:</strong> {{ form.accomplishment.return.reason }}
        </Alert>
        <Alert v-if="accomplishmentOnly" tone="info" class="mb-4">
            Your plan is approved. Enter what you accomplished and your ratings; the targets cannot be changed.
        </Alert>

        <Card v-if="suggestions.length" title="Your reviewer's suggestions" icon="info" class="mb-4">
            <ul class="space-y-1 text-sm">
                <li v-for="s in suggestions" :key="`${s.section}-${s.index}`">
                    <span class="font-medium text-text">{{ s.name }} row {{ s.index + 1 }}:</span>
                    <span class="whitespace-pre-line text-text-muted"> {{ s.text }}</span>
                </li>
            </ul>
        </Card>

        <div class="mb-4 flex flex-wrap items-center gap-3">
            <FormStatusBadge :status="form.status" :label="form.status_label" />
            <div v-if="!accomplishmentOnly" class="inline-flex rounded-md border border-border-strong p-0.5 text-sm" role="group" aria-label="What to edit">
                <button type="button" class="rounded px-3 py-1" :class="mode === 'target' ? 'bg-primary text-white' : 'text-text'" @click="mode = 'target'">Targets</button>
                <button type="button" class="rounded px-3 py-1" :class="mode === 'accomplishment' ? 'bg-primary text-white' : 'text-text'" @click="mode = 'accomplishment'">Accomplishments</button>
            </div>
        </div>

        <div class="space-y-6">
            <Card v-if="headerFields.length" title="Form details">
                <div class="grid gap-4 md:grid-cols-2">
                    <FormGroup v-for="h in headerFields" :id="`h-${h.field_key}`" :key="h.field_key" :label="h.label" :required="h.required">
                        <select v-if="h.data_type === 'tuple'" :id="`h-${h.field_key}`" v-model="data[h.field_key]" :class="inputClass" :disabled="!editable(h)">
                            <option value="">—</option>
                            <option v-for="opt in h.tuple_values ?? []" :key="opt" :value="opt">{{ opt }}</option>
                        </select>
                        <input
                            v-else-if="['int', 'float'].includes(h.data_type)"
                            :id="`h-${h.field_key}`"
                            v-model.number="data[h.field_key]"
                            type="number"
                            step="any"
                            :class="inputClass"
                            :disabled="!editable(h)"
                        />
                        <input
                            v-else-if="h.data_type === 'datetime'"
                            :id="`h-${h.field_key}`"
                            v-model="data[h.field_key]"
                            type="date"
                            :class="inputClass"
                            :disabled="!editable(h)"
                        />
                        <input
                            v-else-if="h.data_type === 'calculated'"
                            :id="`h-${h.field_key}`"
                            :value="data[h.field_key]"
                            :class="inputClass"
                            disabled
                        />
                        <textarea v-else :id="`h-${h.field_key}`" v-model="data[h.field_key]" rows="2" :class="inputClass" :disabled="!editable(h)" />
                    </FormGroup>
                </div>
            </Card>

            <Card v-for="fn in form.functions" :key="fn.key" :title="`${fn.name}${fn.weight === null ? '' : ` · ${Math.round(fn.weight * 100)}%`}`">
                <template v-if="!accomplishmentOnly" #actions><Button size="sm" variant="outline" @click="addRow(fn.key)">Add row</Button></template>

                <p v-if="!data[fn.key].length" class="py-4 text-center text-sm text-text-muted">No rows yet.</p>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="text-left text-xs uppercase tracking-wide text-text-muted">
                            <tr>
                                <th class="px-2 py-2 font-medium">#</th>
                                <th v-for="col in columns" :key="col.field_key" class="min-w-40 px-2 py-2 font-medium">{{ col.label }}</th>
                                <th v-if="cascades" class="min-w-48 px-2 py-2 font-medium">Assign to</th>
                                <th class="px-2 py-2"><span class="sr-only">Remove</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="(row, i) in data[fn.key]" :key="i" class="align-top">
                                <td class="px-2 py-2 text-text-muted">{{ i + 1 }}</td>

                                <td v-for="col in columns" :key="col.field_key" class="px-2 py-2">
                                    <div v-if="col.data_type === 'field_group'" class="grid grid-cols-2 gap-1">
                                        <label v-for="sub in col.sub_fields.filter((s) => s.active !== false)" :key="sub.field_key" class="text-xs text-text-muted">
                                            {{ sub.label }}
                                            <input
                                                v-model.number="row[col.field_key][sub.field_key]"
                                                type="number"
                                                min="0"
                                                max="5"
                                                step="0.01"
                                                :class="inputClass"
                                                :disabled="sub.data_type === 'calculated' || !editable(col)"
                                            />
                                        </label>
                                    </div>
                                    <select
                                        v-else-if="col.data_type === 'tuple'"
                                        v-model="row[col.field_key]"
                                        :class="inputClass"
                                        :disabled="!editable(col) || (rowIsLocked(row) && col.cascadable)"
                                    >
                                        <option value="">—</option>
                                        <option v-for="opt in col.tuple_values ?? []" :key="opt" :value="opt">{{ opt }}</option>
                                    </select>
                                    <input
                                        v-else-if="['int', 'float'].includes(col.data_type)"
                                        v-model.number="row[col.field_key]"
                                        type="number"
                                        step="any"
                                        :class="inputClass"
                                        :disabled="!editable(col)"
                                    />
                                    <input
                                        v-else-if="col.data_type === 'datetime'"
                                        v-model="row[col.field_key]"
                                        type="date"
                                        :class="inputClass"
                                        :disabled="!editable(col)"
                                    />
                                    <textarea
                                        v-else
                                        v-model="row[col.field_key]"
                                        rows="3"
                                        :class="inputClass"
                                        :disabled="!editable(col) || (rowIsLocked(row) && col.cascadable)"
                                    />
                                </td>

                                <td v-if="cascades" class="px-2 py-2">
                                    <ul class="mb-1 flex flex-wrap gap-1">
                                        <li v-for="id in row.cascade_users ?? []" :key="id" class="inline-flex items-center gap-1 rounded-full bg-info-bg px-2 py-0.5 text-xs text-primary">
                                            {{ names[id] ?? `#${id}` }}
                                            <button type="button" class="font-bold" :aria-label="`Unassign ${names[id]}`" @click="unassign(row, id)">×</button>
                                        </li>
                                    </ul>
                                    <PersonPicker :id="`assign-${fn.key}-${i}`" placeholder="Add person" @pick="assign(row, $event)" />
                                </td>

                                <td class="px-2 py-2 text-right">
                                    <button v-if="!rowIsLocked(row) && !accomplishmentOnly" type="button" class="text-xs font-medium text-danger hover:underline" @click="removeRow(fn.key, i)">Remove</button>
                                    <span v-else-if="rowIsLocked(row)" class="text-xs text-text-muted">Cascaded</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>

            <Card title="Comments and recommendations">
                <Textarea id="comments" v-model="data.comments" :rows="4" />
            </Card>

            <Card title="Signatories" description="Who reviews and approves this form.">
                <div class="grid gap-4 md:grid-cols-3">
                    <FormGroup v-if="form.kind !== 'OPCR'" id="m-sup" label="Reviewed by">
                        <PersonPicker id="m-sup" @pick="pickMeta('supervisor', $event)" />
                        <p class="mt-1 text-sm font-medium text-text">{{ labels.supervisor }}</p>
                    </FormGroup>
                    <FormGroup id="m-off" label="Office head">
                        <PersonPicker id="m-off" @pick="pickMeta('office_head', $event)" />
                        <p class="mt-1 text-sm font-medium text-text">{{ labels.office_head }}</p>
                    </FormGroup>
                    <FormGroup id="m-agency" label="Approved by (agency head)">
                        <PersonPicker id="m-agency" @pick="pickMeta('agency_head', $event)" />
                        <p class="mt-1 text-sm font-medium text-text">{{ labels.agency_head }}</p>
                    </FormGroup>
                </div>
            </Card>
        </div>
    </StaffLayout>
</template>
