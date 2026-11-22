<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';

defineProps({ functions: { type: Array, required: true } });

const editing = ref(null); // null = closed, 0 = new, otherwise the function's id
const form = useForm({ key: '', name: '', is_required: false, is_active: true, locked: [] });

const open = (fn) => {
    form.defaults({
        key: fn?.key ?? '',
        name: fn?.name ?? '',
        is_required: fn?.is_required ?? false,
        is_active: fn?.is_active ?? true,
        locked: (fn?.locked ?? []).map((l) => ({ ...l })),
    }).reset();
    editing.value = fn?.id ?? 0;
};

const save = () => {
    const done = { preserveScroll: true, onSuccess: () => (editing.value = null) };

    editing.value === 0 ? form.post('/admin/functions', done) : form.put(`/admin/functions/${editing.value}`, done);
};

const remove = async (fn) => {
    if (await confirm({ title: `Delete ${fn.name}?`, text: 'Turn it off instead if forms already use it.', tone: 'danger', confirmText: 'Delete' })) {
        router.delete(`/admin/functions/${fn.id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Functions and weights" />

    <StaffLayout>
        <PageHeader title="Functions and weights" description="The parts a form is divided into and how much each counts toward the final rating.">
            <template #actions><Button @click="open(null)">Add function</Button></template>
        </PageHeader>

        <Card>
            <ul class="divide-y divide-border">
                <li v-for="fn in functions" :key="fn.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-text">
                            {{ fn.name }} <code class="text-xs text-text-muted">{{ fn.key }}</code>
                            <Badge :tone="fn.is_active ? 'success' : 'neutral'">{{ fn.is_active ? 'Active' : 'Off' }}</Badge>
                            <Badge v-if="fn.is_required" tone="info">required</Badge>
                            <Badge v-if="fn.share !== null" tone="warning">counts {{ fn.share }}% now</Badge>
                        </p>
                        <p class="mt-1 text-xs text-text-muted">
                            <template v-if="fn.locked.length">Fixed: {{ fn.locked.map((l) => `${l.percent}% when ${l.count}+ functions are active`).join(' · ') }}</template>
                            <template v-else>Shares what is left equally with the other functions.</template>
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <Button size="sm" variant="outline" @click="open(fn)">Edit</Button>
                        <Button size="sm" variant="ghost" @click="remove(fn)">Delete</Button>
                    </div>
                </li>
            </ul>
        </Card>

        <Modal :open="editing !== null" :title="editing === 0 ? 'Add function' : 'Edit function'" @close="editing = null">
            <form class="space-y-4" @submit.prevent="save">
                <TextInput v-if="editing === 0" id="fn-key" v-model="form.key" label="Key" required helper-text="Lowercase letters and underscores, e.g. support." :error="form.errors.key" />
                <TextInput id="fn-name" v-model="form.name" label="Name" required :error="form.errors.name" />

                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium text-text">Fixed weight</legend>
                    <p class="text-xs text-text-muted">Leave empty to share equally. "When 3 functions are active, take 60%".</p>
                    <div v-for="(row, i) in form.locked" :key="i" class="flex items-end gap-2">
                        <TextInput :id="`lk-c-${i}`" v-model.number="row.count" label="When active functions ≥" type="number" />
                        <TextInput :id="`lk-p-${i}`" v-model.number="row.percent" label="Takes %" type="number" />
                        <Button size="sm" variant="ghost" @click="form.locked.splice(i, 1)">Remove</Button>
                    </div>
                    <Button size="sm" variant="outline" @click="form.locked.push({ count: 2, percent: 50 })">Add rule</Button>
                </fieldset>

                <div class="flex gap-6">
                    <Checkbox id="fn-req" v-model="form.is_required" label="Required" />
                    <Checkbox id="fn-act" v-model="form.is_active" label="Active" />
                </div>

                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="editing = null">Cancel</Button>
                    <Button type="submit" :disabled="form.processing">Save</Button>
                </div>
            </form>
        </Modal>
    </StaffLayout>
</template>
