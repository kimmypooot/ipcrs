<script setup>
import { reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import UserAvatar from '@cscro8/ui/Components/UI/UserAvatar.vue';

/**
 * Summary List of Individual Performance Ratings (CSC MC No. 06, s. 2012, Annex E): each unit's own
 * rating, its employees' final ratings, and their average, which must not be higher than the unit's.
 */
const props = defineProps({ summary: { type: Object, required: true } });

const filter = reactive({ year: props.summary.year });
const apply = () => router.get('/reports/ratings', { year: filter.year }, { preserveState: true });
const print = () => window.print();
const figure = (n) => (n === null || n === undefined ? '—' : Number(n).toFixed(2));
const exceeding = () => props.summary.units.filter((u) => u.exceeds);
</script>

<template>
    <Head title="Summary of ratings" />

    <StaffLayout>
        <PageHeader
            title="Summary of individual performance ratings"
            description="Each unit's rating and the final rating of its employees. The average of the employees' ratings must not be higher than the unit's own rating."
            :breadcrumbs="[{ label: 'Dashboard', href: '/dashboard' }, { label: 'Summary of ratings' }]"
        >
            <template #actions><Button variant="outline" @click="print">Print</Button></template>
        </PageHeader>

        <form class="mb-4 flex max-w-xs items-end gap-3" @submit.prevent="apply">
            <div class="grow"><TextInput id="r-year" v-model="filter.year" label="Year" type="number" /></div>
            <Button type="submit" variant="outline">Show</Button>
        </form>

        <Alert v-for="u in exceeding()" :key="u.id" tone="warning" class="mb-3">
            <strong>{{ u.name }}:</strong> the employees' average ({{ figure(u.average) }}) is higher than the unit's own rating ({{ figure(u.rating) }}). Under the SPMS it must not be.
            Review the ratings with the Head of Office before they are finalized.
        </Alert>
        <Alert v-if="summary.unrated" tone="info" class="mb-3">{{ summary.unrated }} {{ summary.unrated === 1 ? 'IPCR is' : 'IPCRs are' }} not yet counted: the final rating has not been approved.</Alert>

        <EmptyState v-if="!summary.units.length" title="No units for this year" description="Divisions and field offices appear here once they have a DPCR or FOPCR for the year." icon="chartBar" />

        <div v-else class="space-y-6">
            <Card v-for="u in summary.units" :key="u.id">
                <template #header>
                    <div class="min-w-0">
                        <h2 class="flex flex-wrap items-center gap-2 text-base font-semibold text-text">
                            {{ u.name }}
                            <Badge tone="info">{{ u.kind }}</Badge>
                            <Badge v-if="u.exceeds" tone="warning">Average above the unit's rating</Badge>
                        </h2>
                        <p class="text-sm text-text-muted">{{ u.head }}</p>
                    </div>
                    <Link :href="`/forms/${u.id}`" class="text-sm font-medium text-primary hover:underline">Open the {{ u.kind }}</Link>
                </template>

                <div class="overflow-x-auto rounded-md border border-border">
                    <table class="min-w-full text-sm">
                        <thead class="bg-surface-muted text-left text-xs uppercase tracking-wide text-text-muted">
                            <tr>
                                <th class="px-4 py-2 font-medium">Rating</th>
                                <th class="px-4 py-2 text-right font-medium">Numerical</th>
                                <th class="px-4 py-2 font-medium">Adjectival</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr class="bg-info-bg/40 font-medium">
                                <td class="px-4 py-2 text-text">{{ u.name }} rating</td>
                                <td class="px-4 py-2 text-right tabular-nums text-text">{{ figure(u.rating) }}</td>
                                <td class="px-4 py-2 text-text">{{ u.adjectival ?? '—' }}</td>
                            </tr>
                            <tr v-for="e in u.employees" :key="e.id">
                                <td class="px-4 py-2">
                                    <Link :href="`/forms/${e.id}`" class="flex items-center gap-2 hover:underline">
                                        <UserAvatar :name="e.name" :photo-url="e.photo_url" size="sm" />
                                        <span class="text-text">{{ e.name }}</span>
                                        <span class="hidden text-xs text-text-muted sm:inline">{{ e.position }}</span>
                                    </Link>
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums text-text">{{ figure(e.rating) }}</td>
                                <td class="px-4 py-2 text-text">{{ e.adjectival ?? '—' }}</td>
                            </tr>
                            <tr v-if="!u.employees.length"><td colspan="3" class="px-4 py-4 text-center text-text-muted">No approved final ratings yet.</td></tr>
                            <tr class="bg-surface-muted font-medium">
                                <td class="px-4 py-2 text-text">Average of {{ u.employees.length }} {{ u.employees.length === 1 ? 'employee' : 'employees' }}</td>
                                <td class="px-4 py-2 text-right tabular-nums" :class="u.exceeds ? 'text-warning' : 'text-text'">{{ figure(u.average) }}</td>
                                <td class="px-4 py-2 text-text">{{ u.average_adjectival ?? '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>

            <Card title="Summary">
                <dl class="grid gap-3 text-sm sm:grid-cols-3">
                    <div v-for="u in summary.units" :key="`s-${u.id}`" class="flex justify-between gap-3 sm:block">
                        <dt class="text-text-muted">{{ u.name }}</dt>
                        <dd class="font-medium text-text">{{ figure(u.rating) }} <span class="font-normal text-text-muted">{{ u.adjectival }}</span></dd>
                    </div>
                </dl>
                <p class="mt-4 border-t border-border pt-3 text-sm font-semibold text-text">
                    Average of the units: {{ figure(summary.average) }} <span class="font-normal text-text-muted">{{ summary.adjectival }}</span>
                </p>
            </Card>
        </div>
    </StaffLayout>
</template>
