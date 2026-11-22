<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import MetricCard from '@/Components/Admin/MetricCard.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import ProgressBar from '@cscro8/ui/Components/UI/ProgressBar.vue';
import StackedBar from '@/Components/UI/StackedBar.vue';
import DashboardBanner from '@/Components/Admin/DashboardBanner.vue';
import UserAvatar from '@cscro8/ui/Components/UI/UserAvatar.vue';
import FormStatusBadge from '@/Components/Forms/FormStatusBadge.vue';
import KindBadge from '@/Components/Forms/KindBadge.vue';
import WorkflowStepper from '@/Components/Forms/WorkflowStepper.vue';
import { formatWhen } from '@/Utils/datetime.js';
import { relativeTime } from '@/Utils/relative.js';

const props = defineProps({
    counts: { type: Object, required: true },
    mine: { type: Array, required: true },
    current: { type: Object, default: null },
    my_status: { type: Object, required: true },
    activity: { type: Array, required: true },
    to_review: { type: Array, required: true },
    team: { type: Object, default: null },
    office: { type: Array, default: null },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const can = (permission) => page.props.auth.permissions.includes(permission);


// What needs the person's attention first, said once, with the way to it.
const nudge = computed(() => {
    if (props.counts.to_review) return { text: `${props.counts.to_review} ${props.counts.to_review === 1 ? 'form is' : 'forms are'} waiting for your review.`, href: '/forms/review', action: 'Review now', tone: 'warning' };
    if (props.counts.returned) return { text: 'A form was returned to you for revision.', href: '/forms/mine?status=returned', action: 'Open it', tone: 'danger' };
    // The employee's two sign-offs on their own IPCR.
    if (props.current?.can_commit) return { text: 'Your supervisor prepared your IPCR targets. Read them and commit to them.', href: `/forms/${props.current.id}`, action: 'Review and commit', tone: 'info' };
    if (props.current?.can_acknowledge) return { text: 'Your supervisor assessed your performance. Confirm it was discussed with you.', href: `/forms/${props.current.id}`, action: 'Confirm', tone: 'info' };

    // A unit head's IPCRs: who they are waiting on, or what is theirs to do.
    if (props.team?.plans_due) return { text: `${props.team.plans_due} employee${props.team.plans_due === 1 ? '' : 's'} with a final rating below Satisfactory still ${props.team.plans_due === 1 ? 'has' : 'have'} no professional development plan.`, href: '/forms/review?kind=IPCR&status=approved', action: 'Open them', tone: 'warning' };
    if (props.team?.ready_to_submit) return { text: `${props.team.ready_to_submit} IPCR ${props.team.ready_to_submit === 1 ? 'plan is' : 'plans are'} committed and ready to submit to the Head of Office.`, href: '/forms/review?kind=IPCR&status=draft', action: 'Submit them', tone: 'info' };
    if (props.team?.to_rate) return { text: `${props.team.to_rate} approved IPCR ${props.team.to_rate === 1 ? 'is' : 's are'} waiting for your rating of the accomplishments.`, href: '/forms/review?kind=IPCR&status=approved', action: 'Rate them', tone: 'info' };
    if (props.team?.awaiting_commit) return { text: `${props.team.awaiting_commit} IPCR ${props.team.awaiting_commit === 1 ? 'is' : 's are'} waiting for the employee to commit to the targets.`, href: '/forms/review?kind=IPCR&status=draft', action: 'See who', tone: 'info' };

    return null;
});

const nudgeStyle = { warning: 'border-warning-border bg-warning-bg text-warning', danger: 'border-danger-border bg-danger-bg text-danger', info: 'border-info-border bg-info-bg text-info' };

const statusColors = { draft: 'bg-slate-400', cascaded: 'bg-sky-500', for_approval: 'bg-amber-500', returned: 'bg-red-500', approved: 'bg-emerald-500', completed: 'bg-emerald-700' };
const statusLabels = { draft: 'Draft', cascaded: 'Cascaded', for_approval: 'For approval', returned: 'Returned', approved: 'Approved', completed: 'Completed' };
const segments = (by) => Object.entries(by).map(([status, value]) => ({ label: statusLabels[status] ?? status, value, color: statusColors[status] ?? 'bg-slate-400' }));

const cards = computed(() =>
    [
        can('administer') && { title: 'System Administrator', text: 'Form templates, standards and function weights.', href: '/admin/templates', icon: 'shield' },
        can('monitor') && !can('review') && { title: 'Performance Management Team', text: 'Every form and rating in the office. You can read them; you cannot change them.', href: '/forms/monitor', icon: 'chartBar' },
        can('monitor') && can('review') && { title: 'Management', text: 'Every form in the office, from the OPCR down.', href: '/forms/monitor', icon: 'chartBar' },
        can('review') && { title: 'Unit Head', text: 'Your DPCR or FOPCR and the IPCRs you review.', href: '/forms/review', icon: 'users' },
        { title: 'Staff Member', text: 'Your IPCR: the targets you commit to and your rating.', href: '/forms/mine', icon: 'user' },
    ].filter(Boolean),
);

const typeIcon = (type) => (type.includes('returned') ? 'exclamation' : type.includes('approved') || type === 'completed' ? 'checkCircle' : type.includes('submitted') ? 'upload' : 'bell');
const typeChip = (type) => (type.includes('returned') ? 'bg-danger-bg text-danger' : type.includes('approved') || type === 'completed' ? 'bg-success-bg text-success' : type.includes('submitted') ? 'bg-warning-bg text-warning' : 'bg-info-bg text-info');
</script>

<template>
    <Head title="Dashboard" />

    <StaffLayout>
        <!-- Welcome -->
        <DashboardBanner badge="IPCRS" badge-icon="chartBar" :subtitle="[user.role_label, user.office].filter(Boolean).join(' · ')">
            <template v-if="nudge" #actions>
                <Button variant="secondary" :href="nudge.href">{{ nudge.action }}</Button>
            </template>
            <template v-if="nudge" #notice>{{ nudge.text }}</template>
        </DashboardBanner>

        <!-- Where to go -->
        <section class="mb-6" aria-label="Where to go">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Link
                    v-for="card in cards"
                    :key="card.title"
                    :href="card.href"
                    class="group flex gap-3 rounded-lg border border-border bg-surface p-4 transition hover:-translate-y-0.5 hover:border-primary hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring motion-reduce:transition-none motion-reduce:hover:translate-y-0"
                >
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-info-bg text-primary"><Icon :name="card.icon" size="md" /></span>
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-text group-hover:text-primary">{{ card.title }}</span>
                        <span class="mt-0.5 block text-xs text-text-muted">{{ card.text }}</span>
                    </span>
                    <Icon name="chevronRight" size="sm" class="ml-auto self-center text-text-muted transition-transform group-hover:translate-x-0.5" />
                </Link>
            </div>
        </section>

        <!-- Figures -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <MetricCard label="My forms" :value="counts.mine" icon="documentText" tone="primary">All periods</MetricCard>
            <MetricCard label="Drafts" :value="counts.draft" icon="pencil" tone="info" :progress="counts.mine ? (counts.draft / counts.mine) * 100 : 0">Not yet submitted</MetricCard>
            <MetricCard label="Returned" :value="counts.returned" icon="exclamation" :tone="counts.returned ? 'warning' : 'primary'">Need your revision</MetricCard>
            <MetricCard v-if="counts.to_review !== null" label="To review" :value="counts.to_review" icon="checkCircle" :tone="counts.to_review ? 'warning' : 'success'">Waiting on you</MetricCard>
            <MetricCard v-else label="Approved" :value="counts.approved" icon="checkCircle" tone="success" :progress="counts.mine ? (counts.approved / counts.mine) * 100 : 0">Approved or completed</MetricCard>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <!-- My IPCR now -->
                <Card title="My IPCR this year" icon="documentText">
                    <template v-if="current" #actions><Link :href="`/forms/${current.id}`" class="text-sm font-medium text-primary hover:underline">Open</Link></template>

                    <template v-if="current">
                        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <KindBadge :kind="current.kind" />
                                <span class="text-sm font-medium text-text">{{ current.period_name }}</span>
                                <FormStatusBadge :status="current.status" :label="current.status_label" />
                            </div>
                            <p v-if="current.reviewer" class="text-xs text-text-muted">Reviewed by {{ current.reviewer }}</p>
                        </div>

                        <WorkflowStepper :kind="current.kind" :status="current.status" :accomplishment="current.accomplishment_status" :committed="current.committed" :discussed="current.discussed" />

                        <div class="mt-5 grid gap-4 sm:grid-cols-2">
                            <div class="rounded-lg bg-surface-muted p-4">
                                <p class="text-xs font-medium uppercase tracking-wide text-text-muted">Rows on the form</p>
                                <p class="mt-1 text-2xl font-semibold text-text">{{ current.rows }}</p>
                            </div>
                            <div class="rounded-lg bg-surface-muted p-4">
                                <p class="text-xs font-medium uppercase tracking-wide text-text-muted">Average rating so far</p>
                                <p v-if="current.rating !== null" class="mt-1 text-2xl font-semibold text-text">{{ current.rating }} <span class="text-sm font-normal text-text-muted">{{ current.adjectival }}</span></p>
                                <p v-else class="mt-1 text-sm text-text-muted">Not rated yet</p>
                            </div>
                        </div>
                    </template>

                    <EmptyState v-else title="No IPCR yet" description="Your unit head prepares your IPCR by cascading their division or field office commitments to you. It will appear here." icon="documentText">
                        <template #action><Button variant="outline" href="/forms/mine">Go to my forms</Button></template>
                    </EmptyState>
                </Card>

                <!-- Review queue -->
                <Card v-if="counts.to_review !== null" title="Waiting for my review" icon="checkCircle">
                    <template #actions><Link href="/forms/review" class="text-sm font-medium text-primary hover:underline">View all</Link></template>
                    <EmptyState v-if="!to_review.length" title="Nothing to review" description="Submitted forms from the people you supervise appear here." icon="checkCircle" />
                    <ul v-else class="divide-y divide-border">
                        <li v-for="form in to_review" :key="form.id">
                            <Link :href="`/forms/${form.id}`" class="flex items-center gap-3 py-3 hover:bg-surface-muted/50">
                                <UserAvatar :name="form.owner.name" :photo-url="form.owner.photo_url" size="md" />
                                <span class="min-w-0 grow">
                                    <span class="block truncate text-sm font-medium text-text">{{ form.owner.name }}</span>
                                    <span class="block truncate text-xs text-text-muted">{{ form.kind }} · {{ form.period_name }} · submitted {{ relativeTime(form.submitted_at) }}</span>
                                </span>
                                <FormStatusBadge v-if="form.status === 'for_approval'" status="for_approval" label="Plan" />
                                <FormStatusBadge v-else status="for_approval" label="Accomplishments" />
                            </Link>
                        </li>
                    </ul>
                </Card>

                <!-- Latest forms -->
                <Card title="My latest forms" icon="clock">
                    <template #actions><Link href="/forms/mine" class="text-sm font-medium text-primary hover:underline">View all</Link></template>
                    <StackedBar :segments="segments(my_status)" empty-text="You have no forms yet." class="mb-4" />
                    <ul v-if="mine.length" class="divide-y divide-border">
                        <li v-for="form in mine" :key="form.id">
                            <Link :href="`/forms/${form.id}`" class="flex items-center justify-between gap-3 py-2.5 hover:bg-surface-muted/50">
                                <span class="flex min-w-0 items-center gap-2 text-sm">
                                    <KindBadge :kind="form.kind" />
                                    <span class="truncate font-medium text-text">{{ form.period_name }}</span>
                                    <span class="hidden text-xs text-text-muted sm:inline">updated {{ relativeTime(form.updated_at) }}</span>
                                </span>
                                <FormStatusBadge :status="form.status" :label="form.status_label" />
                            </Link>
                        </li>
                    </ul>
                </Card>
            </div>

            <div class="space-y-6">
                <!-- Team (unit heads) -->
                <Card v-if="team" title="My team" icon="users">
                    <p class="mb-3 text-sm text-text-muted">{{ team.people }} {{ team.people === 1 ? 'person has' : 'people have' }} forms cascaded from yours.</p>
                    <ProgressBar :value="team.completion" label="Plans approved" show-value tone="success" class="mb-4" />
                    <ul class="mb-4 space-y-1 text-sm">
                        <li class="flex justify-between"><span class="text-text-muted">Waiting for the employee to commit</span><span class="font-medium text-text">{{ team.awaiting_commit }}</span></li>
                        <li class="flex justify-between"><span class="text-text-muted">Committed, ready to submit</span><span class="font-medium text-text">{{ team.ready_to_submit }}</span></li>
                        <li v-if="team.plans_due" class="flex justify-between"><span class="text-warning">Development plans due</span><span class="font-medium text-warning">{{ team.plans_due }}</span></li>
                        <li class="flex justify-between"><span class="text-text-muted">Approved, to rate</span><span class="font-medium text-text">{{ team.to_rate }}</span></li>
                    </ul>
                    <p class="mb-1 text-xs font-medium uppercase tracking-wide text-text-muted">Plans</p>
                    <StackedBar :segments="segments(team.plans)" empty-text="Nothing cascaded yet." class="mb-4" />
                    <template v-if="Object.keys(team.accomplishments).length">
                        <p class="mb-1 text-xs font-medium uppercase tracking-wide text-text-muted">Accomplishments</p>
                        <StackedBar
                            :segments="Object.entries(team.accomplishments).map(([s, value]) => ({ label: { draft: 'Not submitted', for_approval: 'For approval', returned: 'Returned', approved: 'Approved' }[s], value, color: { draft: 'bg-slate-400', for_approval: 'bg-amber-500', returned: 'bg-red-500', approved: 'bg-emerald-500' }[s] }))"
                        />
                    </template>
                </Card>

                <!-- Office (management) -->
                <Card v-if="office" title="Office progress" icon="chartBar">
                    <div class="space-y-4">
                        <div v-for="row in office" :key="row.kind">
                            <p class="mb-1 flex items-center gap-2 text-sm font-medium text-text"><KindBadge :kind="row.kind" /> {{ row.total }} {{ row.total === 1 ? 'form' : 'forms' }}</p>
                            <StackedBar :segments="segments(row.by_status)" empty-text="None yet" />
                        </div>
                    </div>
                </Card>

                <!-- Activity -->
                <Card title="Recent activity" icon="bell">
                    <template #actions><Link href="/notifications" class="text-sm font-medium text-primary hover:underline">All</Link></template>
                    <EmptyState v-if="!activity.length" title="No activity yet" description="Updates on your forms appear here." icon="bell" />
                    <ul v-else class="space-y-3">
                        <li v-for="n in activity" :key="n.id">
                            <Link :href="`/forms/${n.form_id}`" class="flex gap-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full" :class="typeChip(n.type)" aria-hidden="true"><Icon :name="typeIcon(n.type)" size="sm" /></span>
                                <span class="min-w-0 text-sm">
                                    <span class="block text-text" :class="{ 'font-medium': !n.read }">{{ n.message }}</span>
                                    <span class="block text-xs text-text-muted" :title="formatWhen(n.created_at)">{{ relativeTime(n.created_at) }}</span>
                                </span>
                            </Link>
                        </li>
                    </ul>
                </Card>
            </div>
        </div>
    </StaffLayout>
</template>
