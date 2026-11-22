<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Pagination from '@cscro8/ui/Components/UI/Pagination.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';

const props = defineProps({ q: { type: String, default: '' }, standards: { type: Object, required: true } });

const search = ref(props.q);
const find = () => router.get('/admin/standards', search.value ? { q: search.value } : {}, { preserveState: true });

const editing = ref(null); // null = closed, 0 = new, otherwise the standard's id
const form = useForm({ strategic_objective: '', indicator: '', target: '', is_active: true });

const open = (standard) => {
    form.defaults({
        strategic_objective: standard?.strategic_objective ?? '',
        indicator: standard?.indicator ?? '',
        target: standard?.target ?? '',
        is_active: standard?.is_active ?? true,
    }).reset();
    editing.value = standard?.id ?? 0;
};

const save = () => {
    const done = { preserveScroll: true, onSuccess: () => (editing.value = null) };

    editing.value === 0 ? form.post('/admin/standards', done) : form.put(`/admin/standards/${editing.value}`, done);
};

const remove = async (standard) => {
    if (await confirm({ title: 'Delete this standard?', tone: 'danger', confirmText: 'Delete' })) {
        router.delete(`/admin/standards/${standard.id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Summary of Standards" />

    <StaffLayout>
        <PageHeader title="Summary of Standards" description="The objective, indicator and target wording people pick from while writing a form.">
            <template #actions><Button @click="open(null)">Add standard</Button></template>
        </PageHeader>

        <Card>
            <form class="mb-4 flex max-w-lg items-end gap-3" @submit.prevent="find">
                <div class="grow"><TextInput id="s-q" v-model="search" label="Search" /></div>
                <Button type="submit" variant="outline">Search</Button>
            </form>

            <EmptyState v-if="!standards.data.length" title="No standards found" icon="documentText" />

            <div v-else class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="border-b border-border text-left text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="py-2 pr-4 font-medium">Strategic objective</th>
                            <th class="py-2 pr-4 font-medium">Indicator</th>
                            <th class="py-2 pr-4 font-medium">Target</th>
                            <th class="py-2 pr-4 font-medium">Status</th>
                            <th class="py-2" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="s in standards.data" :key="s.id" class="align-top">
                            <td class="py-2.5 pr-4 text-text">{{ s.strategic_objective }}</td>
                            <td class="py-2.5 pr-4 text-text">{{ s.indicator }}</td>
                            <td class="py-2.5 pr-4 text-text-muted">{{ s.target }}</td>
                            <td class="py-2.5 pr-4">
                                <button type="button" :aria-label="s.is_active ? 'Turn off' : 'Turn on'" @click="router.post(`/admin/standards/${s.id}/toggle`, {}, { preserveScroll: true })">
                                    <Badge :tone="s.is_active ? 'success' : 'neutral'">{{ s.is_active ? 'Active' : 'Off' }}</Badge>
                                </button>
                            </td>
                            <td class="whitespace-nowrap py-2.5 text-right">
                                <Button size="sm" variant="outline" @click="open(s)">Edit</Button>
                                <Button size="sm" variant="ghost" @click="remove(s)">Delete</Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :prev-url="standards.prev_page_url" :next-url="standards.next_page_url" :current-page="standards.current_page" :last-page="standards.last_page" />
        </Card>

        <Modal :open="editing !== null" :title="editing === 0 ? 'Add standard' : 'Edit standard'" size="lg" @close="editing = null">
            <form class="space-y-4" @submit.prevent="save">
                <TextInput id="e-so" v-model="form.strategic_objective" label="Strategic objective" :error="form.errors.strategic_objective" />
                <FormGroup id="e-ind" label="Indicator" :error="form.errors.indicator"><Textarea id="e-ind" v-model="form.indicator" :rows="3" /></FormGroup>
                <FormGroup id="e-tar" label="Target" :error="form.errors.target"><Textarea id="e-tar" v-model="form.target" :rows="3" /></FormGroup>
                <Checkbox id="e-active" v-model="form.is_active" label="Active (offered while writing a form)" />
                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="editing = null">Cancel</Button>
                    <Button type="submit" :disabled="form.processing">Save</Button>
                </div>
            </form>
        </Modal>
    </StaffLayout>
</template>
