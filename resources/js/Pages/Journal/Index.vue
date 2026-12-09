<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import ErrorSummary from '@cscro8/ui/Components/Feedback/ErrorSummary.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import PersonPicker from '@/Components/Forms/PersonPicker.vue';
import FilterButtons from '@cscro8/ui/Components/UI/FilterButtons.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatLongDate } from '@/Utils/datetime.js';

/**
 * The Performance Monitoring and Coaching Journal (CSC MC No. 06, s. 2012, Annex H): each quarter, what the
 * unit head did to monitor and to coach their people, and how.
 */
const props = defineProps({
    year: { type: Number, required: true },
    quarter: { type: Number, default: null },
    all: { type: Boolean, default: false },
    activities: { type: Object, required: true },
    mechanisms: { type: Object, required: true },
    entries: { type: Array, required: true },
});

const filter = reactive({ year: props.year });
const show = (quarter) => router.get('/journal', { year: filter.year, ...(quarter ? { quarter } : {}) }, { preserveState: true, replace: true });
const quarters = computed(() => [
    { value: '', label: 'Whole year', count: props.entries.length },
    ...[1, 2, 3, 4].map((q) => ({ value: String(q), label: `Quarter ${q}` })),
]);

const adding = ref(false);
const rateeName = ref('');
const today = new Date().toISOString().slice(0, 10);
const form = useForm({ activity: 'monitoring', mechanism: 'one_on_one', mechanism_other: '', held_on: today, ratee_id: null, remarks: '' });
const options = (map) => Object.entries(map).map(([value, label]) => ({ value, label }));
const pickRatee = (person) => {
    form.ratee_id = person.id;
    rateeName.value = person.name;
};
const submit = () => form.post('/journal', { preserveScroll: true, onSuccess: () => { adding.value = false; form.reset('remarks', 'ratee_id'); rateeName.value = ''; } });

const remove = async (entry) => {
    if (await confirm({ title: 'Remove this entry?', tone: 'danger', confirmText: 'Remove' })) router.delete(`/journal/${entry.id}`, { preserveScroll: true });
};

const byQuarter = computed(() => [1, 2, 3, 4].map((q) => ({ quarter: q, items: props.entries.filter((e) => e.quarter === q) })).filter((g) => g.items.length));
const mechanismText = (e) => (e.mechanism === 'other' ? e.mechanism_other : props.mechanisms[e.mechanism]);
</script>

<template>
    <Head title="Monitoring and coaching journal" />

    <StaffLayout>
        <PageHeader
            title="Monitoring and coaching journal"
            description="Record when you monitored the performance of your people and coached them, and how. Kept each quarter, as the SPMS asks."
            :breadcrumbs="[{ label: 'Dashboard', href: '/dashboard' }, { label: 'Coaching journal' }]"
        >
            <template #actions><Button @click="adding = true">Add entry</Button></template>
        </PageHeader>

        <Card>
            <div class="mb-5 flex flex-wrap items-end gap-4">
                <form class="flex items-end gap-2" @submit.prevent="show(props.quarter)">
                    <div class="w-28"><TextInput id="j-year" v-model="filter.year" label="Year" type="number" /></div>
                    <Button type="submit" variant="outline">Show</Button>
                </form>
                <FilterButtons variant="pills" :model-value="quarter ? String(quarter) : ''" :options="quarters" label="Quarter" @update:model-value="(v) => show(v)" />
            </div>

            <EmptyState v-if="!entries.length" title="No entries" description="Add what you did to monitor and coach your people this quarter." icon="clipboard">
                <template #action><Button @click="adding = true">Add entry</Button></template>
            </EmptyState>

            <div v-else class="space-y-6">
                <section v-for="g in byQuarter" :key="g.quarter">
                    <h2 class="mb-2 text-xs font-medium uppercase tracking-wide text-text-muted">Quarter {{ g.quarter }} · {{ year }}</h2>
                    <ul class="divide-y divide-border rounded-md border border-border">
                        <li v-for="e in g.items" :key="e.id" class="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
                            <div class="min-w-0 text-sm">
                                <p class="flex flex-wrap items-center gap-2 font-medium text-text">
                                    <Badge :tone="e.activity === 'coaching' ? 'success' : 'info'">{{ activities[e.activity] }}</Badge>
                                    {{ mechanismText(e) }}
                                    <span class="font-normal text-text-muted">· {{ formatLongDate(e.held_on) }}</span>
                                </p>
                                <p v-if="e.ratee || all" class="text-xs text-text-muted">
                                    <template v-if="all">By {{ e.conductor }}</template><template v-if="all && e.ratee"> · </template><template v-if="e.ratee">With {{ e.ratee }}</template>
                                </p>
                                <p v-if="e.remarks" class="mt-1 whitespace-pre-line text-text-muted">{{ e.remarks }}</p>
                            </div>
                            <Button v-if="e.mine" size="sm" variant="ghost" @click="remove(e)">Remove</Button>
                        </li>
                    </ul>
                </section>
            </div>
        </Card>

        <Modal :open="adding" title="Add a journal entry" @close="adding = false">
            <form class="space-y-4" @submit.prevent="submit">
                <ErrorSummary :errors="form.errors" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormGroup id="j-activity" label="Activity" :error="form.errors.activity"><Select id="j-activity" v-model="form.activity" :options="options(activities)" /></FormGroup>
                    <FormGroup id="j-mech" label="How" :error="form.errors.mechanism"><Select id="j-mech" v-model="form.mechanism" :options="options(mechanisms)" /></FormGroup>
                </div>
                <TextInput v-if="form.mechanism === 'other'" id="j-other" v-model="form.mechanism_other" label="Please specify" required :error="form.errors.mechanism_other" />
                <TextInput id="j-date" v-model="form.held_on" label="Date it was done" type="date" required :error="form.errors.held_on" />
                <FormGroup id="j-ratee" label="With (optional)" helper-text="Leave empty for a group or a memo to everyone." :error="form.errors.ratee_id">
                    <PersonPicker id="j-ratee" @pick="pickRatee" />
                    <p v-if="rateeName" class="mt-1 text-sm font-medium text-text">{{ rateeName }}</p>
                </FormGroup>
                <FormGroup id="j-remarks" label="Remarks" :error="form.errors.remarks"><Textarea id="j-remarks" v-model="form.remarks" :rows="3" :maxlength="2000" /></FormGroup>
                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="adding = false">Cancel</Button>
                    <Button type="submit" :disabled="form.processing">Add</Button>
                </div>
            </form>
        </Modal>
    </StaffLayout>
</template>
