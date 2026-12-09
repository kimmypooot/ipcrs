<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import ErrorSummary from '@cscro8/ui/Components/Feedback/ErrorSummary.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { postJson } from '@/Utils/http.js';

/**
 * The column editor for one template. A column has a key (fixed once made), a
 * label, a data type, whether it belongs to the targets, the accomplishments or
 * both, and whether a cascade locks it. A group holds sub-fields; a calculated
 * sub-field holds a formula (the rating average).
 */
const props = defineProps({
    template: { type: Object, required: true },
    headerTypes: { type: Array, required: true },
    dataTypes: { type: Array, required: true },
    entryTypes: { type: Array, required: true },
});

const base = computed(() => `/admin/templates/${props.template.id}`);
const rename = useForm({ name: props.template.name });

const editing = ref(null); // { parent: key|null, index: number|null }
const field = useForm({ field_key: '', label: '', data_type: 'text', entry_type: '', tuple_values: '', formula: '', required: false, active: true, cascadable: false, field_index: null });
const formulaMessage = ref('');
const formulaOk = ref(true);

const typeOptions = computed(() => (editing.value?.header ? props.headerTypes : props.dataTypes).map((t) => ({ value: t, label: t })));
const entryOptions = [{ value: '', label: 'Both / not set' }, ...props.entryTypes.map((t) => ({ value: t, label: t }))];

const open = (parent, index, header = false) => {
    const source = index === null
        ? null
        : header
          ? props.template.header_fields[index]
          : parent === null
            ? props.template.fields[index]
            : props.template.fields.find((f) => f.field_key === parent).sub_fields[index];

    field.defaults({
        field_key: source?.field_key ?? '',
        label: source?.label ?? '',
        data_type: source?.data_type ?? (parent ? 'int' : 'text'),
        entry_type: source?.entry_type ?? '',
        tuple_values: (source?.tuple_values ?? []).join('\n'),
        formula: source?.formula ?? '',
        required: !!source?.required,
        active: source?.active ?? true,
        cascadable: !!source?.cascadable,
        field_index: index,
    }).reset();
    formulaMessage.value = '';
    editing.value = { parent, index, header };
};

const save = () => {
    const url = editing.value.header
        ? `${base.value}/headers`
        : editing.value.parent
          ? `${base.value}/fields/${editing.value.parent}/sub`
          : `${base.value}/fields`;
    field.post(url, { preserveScroll: true, onSuccess: () => (editing.value = null) });
};

const check = async () => {
    try {
        const result = await postJson(`${base.value}/formula-check`, { formula: field.formula });
        formulaOk.value = result.valid;
        formulaMessage.value = result.message;
    } catch {
        formulaOk.value = false;
        formulaMessage.value = 'The formula could not be checked.';
    }
};

const remove = async (parent, f) => {
    if (!(await confirm({ title: `Remove ${f.label}?`, text: 'Drafts lose this column; filed forms keep their frozen layout.', tone: 'danger', confirmText: 'Remove' }))) return;

    router.delete(parent ? `${base.value}/fields/${parent}/sub/${f.field_key}` : `${base.value}/fields/${f.field_key}`, { preserveScroll: true });
};

const removeHeader = async (f) => {
    if (!(await confirm({ title: `Remove ${f.label}?`, text: 'Drafts lose this field; filed forms keep their frozen layout.', tone: 'danger', confirmText: 'Remove' }))) return;

    router.delete(`${base.value}/headers/${f.field_key}`, { preserveScroll: true });
};

const moveHeader = (index, by) => {
    const order = props.template.header_fields.map((f) => f.field_key);
    const target = index + by;

    if (target < 0 || target >= order.length) return;

    [order[index], order[target]] = [order[target], order[index]];
    router.put(`${base.value}/headers/order`, { order }, { preserveScroll: true });
};

const move = (index, by) => {
    const order = props.template.fields.map((f) => f.field_key);
    const target = index + by;

    if (target < 0 || target >= order.length) return;

    [order[index], order[target]] = [order[target], order[index]];
    router.put(`${base.value}/fields/order`, { order }, { preserveScroll: true });
};

const isGroup = (f) => f.data_type === 'field_group';
</script>

<template>
    <Head :title="template.name" />

    <StaffLayout>
        <PageHeader :title="template.name" :description="`${template.kind} layout · ${template.forms} forms use it`">
            <template #actions>
                <Button variant="outline" href="/admin/templates">Back</Button>
                <Button @click="open(null, null)">Add column</Button>
            </template>
        </PageHeader>

        <Alert v-if="template.is_active && template.forms" tone="warning" class="mb-4">
            This layout is in use. Changes affect drafts and new forms; forms already submitted keep the layout they were frozen to.
        </Alert>

        <Card title="Name" class="mb-6">
            <form class="flex max-w-xl items-end gap-3" @submit.prevent="rename.put(base, { preserveScroll: true })">
                <div class="grow"><TextInput id="t-name" v-model="rename.name" label="Template name" :error="rename.errors.name" /></div>
                <Button type="submit" variant="outline" :disabled="rename.processing">Save</Button>
            </form>
        </Card>

        <Card title="Columns" description="In the order they appear on the form.">
            <EmptyState v-if="!template.fields.length" inline title="No columns yet." description="Add the first one." />

            <ul v-else class="divide-y divide-border">
                <li v-for="(f, i) in template.fields" :key="f.field_key" class="py-3">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-text">
                                {{ f.label }}
                                <code class="text-xs text-text-muted">{{ f.field_key }}</code>
                                <Badge>{{ f.data_type }}</Badge>
                                <Badge v-if="f.entry_type" tone="info">{{ f.entry_type }}</Badge>
                                <Badge v-if="f.cascadable" tone="warning">cascadable</Badge>
                                <Badge v-if="f.required" tone="neutral">required</Badge>
                                <Badge :tone="f.active ? 'success' : 'neutral'">{{ f.active ? 'shown' : 'hidden' }}</Badge>
                            </p>
                        </div>
                        <div class="flex gap-1">
                            <Button size="sm" variant="ghost" :disabled="i === 0" @click="move(i, -1)">Up</Button>
                            <Button size="sm" variant="ghost" :disabled="i === template.fields.length - 1" @click="move(i, 1)">Down</Button>
                            <Button size="sm" variant="outline" @click="open(null, i)">Edit</Button>
                            <Button size="sm" variant="ghost" @click="remove(null, f)">Remove</Button>
                        </div>
                    </div>

                    <div v-if="isGroup(f)" class="mt-2 rounded-md bg-surface-muted p-3">
                        <ul class="space-y-1 text-sm">
                            <li v-for="(s, j) in f.sub_fields ?? []" :key="s.field_key" class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-text">
                                    {{ s.label }} <code class="text-xs text-text-muted">{{ s.field_key }}</code>
                                    <Badge>{{ s.data_type }}</Badge>
                                    <span v-if="s.formula" class="ml-1 text-xs text-text-muted">has formula</span>
                                </span>
                                <span class="flex gap-1">
                                    <Button size="sm" variant="outline" @click="open(f.field_key, j)">Edit</Button>
                                    <Button size="sm" variant="ghost" @click="remove(f.field_key, s)">Remove</Button>
                                </span>
                            </li>
                        </ul>
                        <Button class="mt-2" size="sm" variant="outline" @click="open(f.field_key, null)">Add sub-field</Button>
                    </div>
                </li>
            </ul>
        </Card>

        <Card title="Header fields" description="Inputs for the form as a whole, shown above the table (not part of any row)." class="mt-6">
            <template #actions><Button size="sm" variant="outline" @click="open(null, null, true)">Add header field</Button></template>

            <p v-if="!template.header_fields.length" class="py-4 text-center text-sm text-text-muted">No header fields.</p>

            <ul v-else class="divide-y divide-border">
                <li v-for="(f, i) in template.header_fields" :key="f.field_key" class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-text">
                        {{ f.label }}
                        <code class="text-xs text-text-muted">{{ f.field_key }}</code>
                        <Badge>{{ f.data_type }}</Badge>
                        <Badge v-if="f.entry_type" tone="info">{{ f.entry_type }}</Badge>
                        <Badge v-if="f.required" tone="neutral">required</Badge>
                        <Badge :tone="f.active ? 'success' : 'neutral'">{{ f.active ? 'shown' : 'hidden' }}</Badge>
                    </p>
                    <div class="flex gap-1">
                        <Button size="sm" variant="ghost" :disabled="i === 0" @click="moveHeader(i, -1)">Up</Button>
                        <Button size="sm" variant="ghost" :disabled="i === template.header_fields.length - 1" @click="moveHeader(i, 1)">Down</Button>
                        <Button size="sm" variant="outline" @click="open(null, i, true)">Edit</Button>
                        <Button size="sm" variant="ghost" @click="removeHeader(f)">Remove</Button>
                    </div>
                </li>
            </ul>
        </Card>

        <Modal :open="!!editing" :title="`${editing?.index === null ? 'Add' : 'Edit'} ${editing?.header ? 'header field' : 'column'}`" size="lg" @close="editing = null">
            <form class="space-y-4" @submit.prevent="save">
                <ErrorSummary :errors="field.errors" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <TextInput id="f-label" v-model="field.label" label="Label" required :error="field.errors.label" />
                    <TextInput id="f-key" v-model="field.field_key" label="Key" :disabled="editing?.index !== null" :error="field.errors.field_key" />
                    <FormGroup id="f-type" label="Data type" :error="field.errors.data_type">
                        <Select id="f-type" v-model="field.data_type" :options="typeOptions" />
                    </FormGroup>
                    <FormGroup v-if="!editing?.parent" id="f-entry" label="Used for" :error="field.errors.entry_type">
                        <Select id="f-entry" v-model="field.entry_type" :options="entryOptions" />
                    </FormGroup>
                </div>

                <FormGroup v-if="field.data_type === 'tuple'" id="f-tuple" label="Choices (one per line)">
                    <Textarea id="f-tuple" v-model="field.tuple_values" :rows="4" />
                </FormGroup>

                <FormGroup v-if="field.data_type === 'calculated'" id="f-formula" label="Formula" helper-text="Reference columns as $FIELD['rating.quality']. LET, IF, IFS, ROUND, AVERAGE and more are supported.">
                    <Textarea id="f-formula" v-model="field.formula" :rows="6" />
                    <div class="mt-2 flex items-center gap-3">
                        <Button size="sm" variant="outline" @click="check">Check formula</Button>
                        <span v-if="formulaMessage" class="text-sm" :class="formulaOk ? 'text-success' : 'text-danger'">{{ formulaMessage }}</span>
                    </div>
                </FormGroup>

                <div class="flex flex-wrap gap-6">
                    <Checkbox id="f-required" v-model="field.required" label="Required" />
                    <template v-if="!editing?.parent">
                        <Checkbox id="f-active" v-model="field.active" label="Shown on the form" />
                        <Checkbox v-if="!editing?.header" id="f-cascade" v-model="field.cascadable" label="Cascadable (locked once cascaded)" />
                    </template>
                </div>

                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="editing = null">Cancel</Button>
                    <Button type="submit" :disabled="field.processing">Save</Button>
                </div>
            </form>
        </Modal>
    </StaffLayout>
</template>
