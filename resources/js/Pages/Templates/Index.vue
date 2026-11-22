<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatWhen } from '@/Utils/datetime.js';

const props = defineProps({
    templates: { type: Array, required: true },
    types: { type: Array, required: true },
});

const typeOptions = props.types.map((t) => ({ value: t.id, label: `${t.code} — ${t.name}` }));

const creating = ref(false);
const copying = ref(null);
const create = useForm({ name: '', form_type_id: props.types[0]?.id });
const copy = useForm({ name: '', form_type_id: null });

const openCopy = (template) => {
    copy.name = `${template.name} (copy)`;
    copy.form_type_id = template.form_type_id;
    copying.value = template;
};

const submitCreate = () => create.post('/admin/templates', { onSuccess: () => (creating.value = false) });
const submitCopy = () => copy.post(`/admin/templates/${copying.value.id}/copy`, { onSuccess: () => (copying.value = null) });

const activate = async (template) => {
    if (await confirm({ title: `Use ${template.name}?`, text: `New ${template.kind} forms will use this layout. Forms already past draft keep the layout they were frozen to.`, confirmText: 'Use this layout' })) {
        router.post(`/admin/templates/${template.id}/activate`, {}, { preserveScroll: true });
    }
};

const remove = async (template) => {
    if (await confirm({ title: `Delete ${template.name}?`, text: 'This cannot be undone.', tone: 'danger', confirmText: 'Delete' })) {
        router.delete(`/admin/templates/${template.id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Form templates" />

    <StaffLayout>
        <PageHeader title="Form templates" description="The columns of each form. A form past draft is frozen to the version it was filed on.">
            <template #actions><Button @click="creating = true">Create template</Button></template>
        </PageHeader>

        <div class="space-y-4">
            <Card v-for="t in templates" :key="t.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="flex flex-wrap items-center gap-2 text-base font-semibold text-text">
                            {{ t.name }}
                            <Badge :tone="t.is_active ? 'success' : 'neutral'">{{ t.is_active ? 'In use' : 'Not in use' }}</Badge>
                            <Badge tone="info">{{ t.kind }}</Badge>
                        </h2>
                        <p class="mt-1 text-sm text-text-muted">{{ t.columns.join(' · ') || 'No columns yet' }}</p>
                        <p class="mt-1 text-xs text-text-muted">{{ t.forms }} {{ t.forms === 1 ? 'form' : 'forms' }} · {{ t.versions }} frozen {{ t.versions === 1 ? 'version' : 'versions' }} · updated {{ formatWhen(t.updated_at) }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" :href="`/admin/templates/${t.id}`">Edit columns</Button>
                        <Button variant="outline" size="sm" @click="openCopy(t)">Copy</Button>
                        <Button v-if="!t.is_active" variant="outline" size="sm" @click="activate(t)">Use this layout</Button>
                        <Button v-if="!t.is_active && !t.forms" variant="ghost" size="sm" @click="remove(t)">Delete</Button>
                    </div>
                </div>
            </Card>
        </div>

        <Modal :open="creating" title="Create template" @close="creating = false">
            <form class="space-y-4" @submit.prevent="submitCreate">
                <TextInput id="c-name" v-model="create.name" label="Name" required :error="create.errors.name" />
                <FormGroup id="c-type" label="Kind of form" :error="create.errors.form_type_id">
                    <Select id="c-type" v-model="create.form_type_id" :options="typeOptions" />
                </FormGroup>
                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="creating = false">Cancel</Button>
                    <Button type="submit" :disabled="create.processing">Create</Button>
                </div>
            </form>
        </Modal>

        <Modal :open="!!copying" title="Copy template" @close="copying = null">
            <form class="space-y-4" @submit.prevent="submitCopy">
                <TextInput id="k-name" v-model="copy.name" label="Name of the copy" required :error="copy.errors.name" />
                <FormGroup id="k-type" label="Kind of form" :error="copy.errors.form_type_id">
                    <Select id="k-type" v-model="copy.form_type_id" :options="typeOptions" />
                </FormGroup>
                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="copying = null">Cancel</Button>
                    <Button type="submit" :disabled="copy.processing">Copy</Button>
                </div>
            </form>
        </Modal>
    </StaffLayout>
</template>
