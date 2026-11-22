<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Pagination from '@cscro8/ui/Components/UI/Pagination.vue';
import UserAvatar from '@cscro8/ui/Components/UI/UserAvatar.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import PersonPicker from '@/Components/Forms/PersonPicker.vue';
import FilterChips from '@/Components/Forms/FilterChips.vue';
import FormStatusBadge from '@/Components/Forms/FormStatusBadge.vue';
import KindBadge from '@/Components/Forms/KindBadge.vue';
import { formatLongDate } from '@/Utils/datetime.js';
import { relativeTime } from '@/Utils/relative.js';

const props = defineProps({
    scope: { type: String, required: true },
    filters: { type: Object, required: true },
    statusCounts: { type: Object, required: true },
    kindCounts: { type: Object, required: true },
    forms: { type: Object, required: true },
    kinds: { type: Array, required: true },
    statuses: { type: Array, required: true },
    creatable: { type: Array, required: true },
    periods: { type: Array, required: true },
});

const titles = { mine: 'My forms', review: 'For my review', monitor: 'All forms' };
const descriptions = {
    mine: 'The performance commitments you own.',
    review: 'Forms submitted by, or cascaded to, the people you supervise.',
    monitor: 'Every form in the office, for monitoring.',
};
const crumbs = computed(() => [{ label: 'Dashboard', href: '/dashboard' }, { label: titles[props.scope] }]);

// Filters apply as soon as they change; typing in the search waits for a pause.
const filter = reactive({ kind: props.filters.kind ?? '', status: props.filters.status ?? '', year: props.filters.year ?? '', q: props.filters.q ?? '', archived: props.filters.archived ? '1' : '' });

const apply = () => {
    const query = Object.fromEntries(Object.entries(filter).filter(([, v]) => v !== '' && v !== null));
    router.get(`/forms/${props.scope}`, query, { preserveState: true, preserveScroll: true, replace: true });
};

let timer;
watch(() => filter.q, () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(apply, 350);
});
watch(() => [filter.kind, filter.status, filter.year, filter.archived], apply);

const hasFilters = computed(() => Object.values(filter).some((v) => v !== ''));
const clear = () => {
    Object.assign(filter, { kind: '', status: '', year: '', q: '', archived: '' });
};

const totalByStatus = computed(() => Object.values(props.statusCounts).reduce((a, b) => a + b, 0));
const totalByKind = computed(() => Object.values(props.kindCounts).reduce((a, b) => a + b, 0));
const statusOptions = computed(() => [{ value: '', label: 'All', count: totalByStatus.value }, ...props.statuses.map((s) => ({ ...s, count: props.statusCounts[s.value] ?? 0 })).filter((s) => s.count || s.value === filter.status)]);
const kindOptions = computed(() => [{ value: '', label: 'All kinds', count: totalByKind.value }, ...props.kinds.map((k) => ({ value: k.value, label: k.value, count: props.kindCounts[k.value] ?? 0 })).filter((k) => k.count || k.value === filter.kind)]);

// The same filters as the list, so the zip holds what the list shows.
const reportUrl = (format) => {
    const query = new URLSearchParams({ ...Object.fromEntries(Object.entries(props.filters).filter(([, v]) => v !== '' && v !== null && v !== undefined)), format });

    return `/forms/${props.scope}/report?${query}`;
};

const open = (form) => router.visit(`/forms/${form.id}`);

const creating = ref(false);
const supervisorName = ref('');
const create = useForm({ kind: props.creatable.at(-1)?.value ?? 'IPCR', period_name: 'Annual', period_start: '', period_end: '', supervisor_user_id: null });
const periodOptions = computed(() => props.periods.map((p) => ({ value: p, label: p })));
const needsSupervisor = computed(() => create.kind === 'IPCR');
const submitCreate = () => create.post('/forms', { onSuccess: () => (creating.value = false) });
const pickSupervisor = (person) => {
    create.supervisor_user_id = person.id;
    supervisorName.value = person.name;
};
</script>

<template>
    <Head :title="titles[scope]" />

    <StaffLayout>
        <PageHeader :title="titles[scope]" :description="descriptions[scope]" :breadcrumbs="crumbs">
            <template #actions>
                <Button variant="outline" :href="reportUrl('pdf')" external>Report (PDF)</Button>
                <Button variant="outline" :href="reportUrl('xlsx')" external>Report (Excel)</Button>
                <Button v-if="scope === 'mine' && creatable.length" @click="creating = true">New form</Button>
            </template>
        </PageHeader>

        <Card>
            <!-- Filters -->
            <div class="mb-5 space-y-3">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="relative min-w-56 grow sm:max-w-sm">
                        <Icon name="search" size="sm" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-text-muted" />
                        <input
                            v-model="filter.q"
                            type="search"
                            placeholder="Search by owner's name"
                            aria-label="Search by owner's name"
                            class="block w-full rounded-md border border-border-strong bg-surface py-2 pl-9 pr-3 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-focus-ring"
                        />
                    </div>
                    <div class="w-32"><TextInput id="f-year" v-model="filter.year" label="Year" type="number" /></div>
                    <label class="flex items-center gap-2 pb-2 text-sm text-text">
                        <input v-model="filter.archived" type="checkbox" true-value="1" false-value="" class="rounded border-border-strong" /> Archived
                    </label>
                    <Button v-if="hasFilters" variant="ghost" size="sm" @click="clear">Clear filters</Button>
                </div>
                <FilterChips v-model="filter.kind" :options="kindOptions" label="Kind of form" />
                <FilterChips v-model="filter.status" :options="statusOptions" label="Status" />
            </div>

            <EmptyState v-if="!forms.data.length" :title="hasFilters ? 'No forms match these filters' : 'No forms yet'" :description="hasFilters ? 'Try removing a filter.' : 'Forms appear here as they are created or cascaded to you.'" icon="documentText">
                <template #action>
                    <Button v-if="hasFilters" variant="outline" @click="clear">Clear filters</Button>
                    <Button v-else-if="scope === 'mine' && creatable.length" @click="creating = true">Create a form</Button>
                </template>
            </EmptyState>

            <div v-else class="overflow-x-auto rounded-md border border-border">
                <table class="min-w-full text-sm">
                    <thead class="sticky top-0 bg-surface-muted text-left text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-2.5 font-medium">Owner</th>
                            <th class="px-4 py-2.5 font-medium">Form</th>
                            <th class="px-4 py-2.5 font-medium">Period</th>
                            <th class="px-4 py-2.5 text-right font-medium">Rows</th>
                            <th class="px-4 py-2.5 font-medium">Status</th>
                            <th class="px-4 py-2.5 font-medium">Updated</th>
                            <th class="px-4 py-2.5"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="form in forms.data" :key="form.id" class="cursor-pointer transition-colors hover:bg-info-bg/40" @click="open(form)">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <UserAvatar :name="form.owner.name" :photo-url="form.owner.photo_url" size="md" />
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-text">{{ form.owner.name }}</p>
                                        <p class="truncate text-xs text-text-muted">{{ form.owner.position }}<template v-if="form.owner.office"> · {{ form.owner.office }}</template></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3"><KindBadge :kind="form.kind" /> <span class="ml-1 text-xs text-text-muted">#{{ form.id }}</span></td>
                            <td class="px-4 py-3 text-text">
                                {{ form.period_name }}
                                <span class="block text-xs text-text-muted">{{ formatLongDate(form.period_start) }} – {{ formatLongDate(form.period_end) }}</span>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-text">{{ form.rows }}</td>
                            <td class="px-4 py-3">
                                <FormStatusBadge :status="form.status" :label="form.status_label" />
                                <span v-if="form.kind === 'IPCR' && form.status === 'approved' && form.accomplishment_status !== 'draft'" class="mt-1 block text-xs text-text-muted">Accomplishments: {{ form.accomplishment_label.toLowerCase() }}</span>
                                <span v-if="form.archived" class="mt-1 block text-xs text-warning">Archived</span>
                            </td>
                            <td class="px-4 py-3 text-xs text-text-muted" :title="form.updated_at">{{ relativeTime(form.updated_at) }}</td>
                            <td class="px-4 py-3 text-right" @click.stop>
                                <Link :href="`/forms/${form.id}`" class="inline-flex items-center gap-1 font-medium text-primary hover:underline">Open <Icon name="chevronRight" size="sm" /></Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-text-muted">
                <span v-if="forms.total">Showing {{ forms.from }}–{{ forms.to }} of {{ forms.total }}</span>
            </div>
            <Pagination :prev-url="forms.prev_page_url" :next-url="forms.next_page_url" :current-page="forms.current_page" :last-page="forms.last_page" />
        </Card>

        <Modal :open="creating" title="New form" @close="creating = false">
            <form class="space-y-4" @submit.prevent="submitCreate">
                <FormGroup id="n-kind" label="Kind of form" :error="create.errors.kind">
                    <Select id="n-kind" v-model="create.kind" :options="creatable.map((k) => ({ value: k.value, label: `${k.value} — ${k.label}` }))" />
                </FormGroup>
                <FormGroup id="n-period" label="Period" :error="create.errors.period_name">
                    <Select id="n-period" v-model="create.period_name" :options="periodOptions" />
                </FormGroup>
                <div v-if="create.period_name === 'Custom'" class="grid grid-cols-2 gap-3">
                    <TextInput id="n-start" v-model="create.period_start" label="From" type="date" :error="create.errors.period_start" />
                    <TextInput id="n-end" v-model="create.period_end" label="To" type="date" :error="create.errors.period_end" />
                </div>
                <FormGroup v-if="needsSupervisor" id="n-sup" label="Who reviews your IPCR?" :error="create.errors.supervisor_user_id" helper-text="Usually your division or field office head.">
                    <PersonPicker id="n-sup" @pick="pickSupervisor" />
                    <p v-if="supervisorName" class="mt-1 text-sm font-medium text-text">{{ supervisorName }}</p>
                </FormGroup>
                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="creating = false">Cancel</Button>
                    <Button type="submit" :disabled="create.processing">Create</Button>
                </div>
            </form>
        </Modal>
    </StaffLayout>
</template>
