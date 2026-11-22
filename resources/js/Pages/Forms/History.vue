<script setup>
import { Head, Link } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import FormStatusBadge from '@/Components/Forms/FormStatusBadge.vue';
import FormTable from '@/Components/Forms/FormTable.vue';
import { formatWhen } from '@/Utils/datetime.js';

defineProps({
    form: { type: Object, required: true },
    revisions: { type: Array, required: true },
    selected: { type: Number, default: null },
    snapshot: { type: Object, default: null },
});
</script>

<template>
    <Head :title="`History of ${form.kind} #${form.id}`" />

    <StaffLayout>
        <PageHeader :title="`History · ${form.kind} #${form.id}`" :description="`${form.owner.name} · ${form.period_name}`">
            <template #actions><Button variant="outline" :href="`/forms/${form.id}`">Back to the form</Button></template>
        </PageHeader>

        <EmptyState
            v-if="!revisions.length"
            title="No history yet"
            description="A copy of the form is kept each time it is submitted, returned, approved or completed."
            icon="clock"
        />

        <div v-else class="grid gap-6 lg:grid-cols-3">
            <Card title="Revisions" icon="clock">
                <ol class="divide-y divide-border text-sm">
                    <li v-for="r in revisions" :key="r.id">
                        <Link
                            :href="`/forms/${form.id}/history?revision=${r.id}`"
                            preserve-scroll
                            class="block py-2.5 hover:bg-surface-muted/60"
                            :class="r.id === selected ? 'font-semibold text-primary' : 'text-text'"
                        >
                            <span class="capitalize">{{ r.event }}</span>
                            <span class="block text-xs font-normal text-text-muted">{{ r.actor ?? 'system' }} · {{ formatWhen(r.at) }}</span>
                        </Link>
                    </li>
                </ol>
            </Card>

            <div class="lg:col-span-2">
                <Card v-if="snapshot">
                    <template #header>
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-semibold text-text">Form as it was</h2>
                            <FormStatusBadge :status="revisions.find((r) => r.id === selected)?.status ?? 'draft'" />
                        </div>
                    </template>
                    <FormTable :form="snapshot" />
                    <div v-if="snapshot.data.comments" class="mt-6 rounded-md bg-surface-muted p-3 text-sm">
                        <p class="mb-1 font-medium text-text">Comments and recommendations</p>
                        <p class="whitespace-pre-line text-text-muted">{{ snapshot.data.comments }}</p>
                    </div>
                </Card>
            </div>
        </div>
    </StaffLayout>
</template>
