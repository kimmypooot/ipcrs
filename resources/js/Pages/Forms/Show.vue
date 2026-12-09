<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import ProgressBar from '@cscro8/ui/Components/UI/ProgressBar.vue';
import UserAvatar from '@cscro8/ui/Components/UI/UserAvatar.vue';
import Modal from '@cscro8/ui/Components/Feedback/Modal.vue';
import ErrorSummary from '@cscro8/ui/Components/Feedback/ErrorSummary.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import FormStatusBadge from '@/Components/Forms/FormStatusBadge.vue';
import FormTable from '@/Components/Forms/FormTable.vue';
import KindBadge from '@/Components/Forms/KindBadge.vue';
import WorkflowStepper from '@/Components/Forms/WorkflowStepper.vue';
import ActivityTimeline from '@/Components/Forms/ActivityTimeline.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog.js';
import { formatLongDate } from '@/Utils/datetime.js';

const props = defineProps({ form: { type: Object, required: true } });

const f = computed(() => props.form);
const base = computed(() => `/forms/${f.value.id}`);
const acc = computed(() => f.value.accomplishment);
const crumbs = computed(() => [{ label: 'Dashboard', href: '/dashboard' }, { label: 'Forms', href: '/forms/mine' }, { label: `${f.value.kind} #${f.value.id}` }]);

const nothingToDo = computed(() => ![...Object.values(f.value.can), ...Object.values(acc.value.can), f.value.can_copy].some(Boolean));

// --- Plain moves (confirmed, then posted) ---------------------------------------------
const act = async (path, options) => {
    if (options && !(await confirm(options))) return;
    router.post(`${base.value}/${path}`, {}, { preserveScroll: true });
};

const archive = async () => {
    if (await confirm({ title: 'Archive this form?', text: 'It leaves your lists but can be restored.', tone: 'danger', confirmText: 'Archive' })) {
        router.post(`${base.value}/archive`);
    }
};

// --- Professional development plan ------------------------------------------------------
const planning = ref(false);
const existing = props.form.development_plan.plan ?? {};
const plan = useForm(Object.fromEntries(['aim', 'objective', 'target_date', 'review_date', 'achieved_date', 'task', 'outcome', 'comments', 'next_step', 'notice_given_on'].map((k) => [k, existing[k] ? String(existing[k]).slice(0, 10) : ''])));
const savePlan = () => plan.put(`${base.value}/development-plan`, { preserveScroll: true, onSuccess: () => (planning.value = false) });

// --- Copy -----------------------------------------------------------------------------
const copying = ref(false);
const copy = useForm({ mode: 'target', period_name: 'Annual', period_start: '', period_end: '' });
const submitCopy = () => copy.post(`${base.value}/copy`, { onSuccess: () => (copying.value = false) });
const periodOptions = ['1st Semester', '2nd Semester', 'Annual', 'Custom'].map((p) => ({ value: p, label: p }));
const copyModes = [
    { value: 'target', label: 'Targets only (accomplishments and ratings left empty)' },
    { value: 'accomplishment', label: 'Everything, including accomplishments' },
];

// --- Approve / return: for the plan, and then for its accomplishments -------------------
const suggest = (note) => router.post(`${base.value}/suggestions`, note, { preserveScroll: true });

const phase = ref('plan');
const approving = ref(false);
const returning = ref(false);
const approve = useForm({ comments: '' });
const giveBack = useForm({ reason: '' });
const reviewPath = (action) => (phase.value === 'accomplishment' ? `${base.value}/accomplishment/${action}` : `${base.value}/${action}`);
const openApprove = (which) => {
    phase.value = which;
    approving.value = true;
};
const openReturn = (which) => {
    phase.value = which;
    returning.value = true;
};
const submitApprove = () => approve.post(reviewPath('approve'), { preserveScroll: true, onSuccess: () => (approving.value = false) });
const submitReturn = () => giveBack.post(reviewPath('return'), { preserveScroll: true, onSuccess: () => (returning.value = false) });

// Rating figures: the bar shows the average on the 1–5 scale.
const ratingTone = (average) => (average >= 4.5 ? 'success' : average >= 3.5 ? 'primary' : average >= 2.5 ? 'warning' : 'danger');
</script>

<template>
    <Head :title="`${form.kind} #${form.id}`" />

    <StaffLayout>
        <PageHeader :title="`${form.kind} · ${form.period_name}`" :description="form.kind_label" :breadcrumbs="crumbs">
            <template #actions>
                <Button variant="outline" :href="`${base}/history`">History</Button>
                <Button variant="outline" :href="`${base}/print`" external>Print</Button>
                <Button variant="outline" :href="`${base}/export/pdf`" external>PDF</Button>
                <Button variant="outline" :href="`${base}/export/xlsx`" external>Excel</Button>
                <Button v-if="form.can.update" :href="`${base}/edit`">Edit</Button>
                <Button v-else-if="acc.can.editAccomplishment" :href="`${base}/edit`">Enter accomplishments</Button>
            </template>
        </PageHeader>

        <Alert v-if="form.archived" tone="warning" class="mb-4">This form is archived.</Alert>
        <Alert v-if="form.status === 'returned' && form.return" tone="danger" class="mb-4"><strong>Returned for revision:</strong> {{ form.return.reason }}</Alert>
        <Alert v-if="acc.status === 'returned' && acc.return" tone="danger" class="mb-4"><strong>Accomplishments returned for revision:</strong> {{ acc.return.reason }}</Alert>

        <!-- Whose move it is on an IPCR (CSC MC No. 06, s. 2012) -->
        <Alert v-if="form.kind === 'IPCR' && form.can.commit" tone="info" class="mb-4">
            <strong>Your supervisor prepared these targets.</strong> Read them, talk to your supervisor if anything is unclear, then commit to them. By committing you agree to be rated on these targets for the period.
        </Alert>
        <Alert v-else-if="form.kind === 'IPCR' && ['draft', 'returned'].includes(form.status) && !form.signoffs.commit && form.can.update" tone="warning" class="mb-4">
            The employee has not yet committed to these targets. Discuss and agree on them first; the plan can be submitted for approval only after they commit.
        </Alert>
        <Alert v-else-if="form.kind === 'IPCR' && form.can.submit" tone="success" class="mb-4">
            {{ form.owner.name }} committed to these targets. You can submit the plan to the Head of Office{{ form.head_of_office ? ` (${form.head_of_office.name})` : '' }} for approval.
        </Alert>
        <Alert v-if="form.kind === 'IPCR' && form.can.acknowledge" tone="info" class="mb-4">
            <strong>Your supervisor has assessed your performance.</strong> Once the assessment has been discussed with you, confirm it below. The rating can go to the Head of Office only after that.
        </Alert>
        <Alert v-else-if="acc.can.editAccomplishment" tone="info" class="mb-4">
            The plan is approved. Rate the accomplishments from the records of performance (there is no self-rating), discuss the assessment with {{ form.owner.name }}, and submit after they confirm it.
        </Alert>

        <!-- Who, which period, and where it is on its way -->
        <section class="mb-6 rounded-lg border border-border bg-surface p-5">
            <div class="flex flex-wrap items-center gap-4">
                <UserAvatar :name="form.owner.name" :photo-url="form.owner.photo_url" size="lg" />
                <div class="min-w-0 grow">
                    <p class="truncate text-lg font-semibold text-text">{{ form.owner.name }}</p>
                    <p class="truncate text-sm text-text-muted">{{ form.owner.position }}<template v-if="form.owner.office"> · {{ form.owner.office }}</template></p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <KindBadge :kind="form.kind" />
                    <FormStatusBadge :status="form.status" :label="form.status_label" />
                    <FormStatusBadge v-if="form.kind === 'IPCR' && form.status === 'approved' && acc.status !== 'draft'" :status="acc.status" :label="`Accomplishments ${acc.label.toLowerCase()}`" />
                </div>
            </div>
            <dl class="mt-4 grid gap-4 border-t border-border pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div><dt class="text-xs font-medium uppercase tracking-wide text-text-muted">Covers</dt><dd class="mt-0.5 text-text">{{ formatLongDate(form.period_start) }} – {{ formatLongDate(form.period_end) }}</dd></div>
                <div><dt class="text-xs font-medium uppercase tracking-wide text-text-muted">Reviewed by</dt><dd class="mt-0.5 text-text">{{ form.supervisor?.name ?? '—' }}</dd></div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-text-muted">Cascaded from</dt>
                    <dd class="mt-0.5"><Link v-if="form.parent" :href="`/forms/${form.parent.id}`" class="text-primary hover:underline">{{ form.parent.kind }} · {{ form.parent.owner }}</Link><span v-else class="text-text">—</span></dd>
                </div>
                <div v-if="form.kind === 'IPCR'">
                    <dt class="text-xs font-medium uppercase tracking-wide text-text-muted">Head of Office</dt>
                    <dd class="mt-0.5 text-text">{{ form.head_of_office?.name ?? '—' }}</dd>
                </div>
                <div v-if="form.kind === 'IPCR'">
                    <dt class="text-xs font-medium uppercase tracking-wide text-text-muted">Employee's commitment</dt>
                    <dd class="mt-0.5 text-text">{{ form.signoffs.commit ? `Committed ${formatLongDate(form.signoffs.commit.at)}` : 'Not yet' }}</dd>
                </div>
                <div v-if="form.kind === 'IPCR' && form.status === 'approved'">
                    <dt class="text-xs font-medium uppercase tracking-wide text-text-muted">Assessment discussed</dt>
                    <dd class="mt-0.5 text-text">{{ form.signoffs.discussed ? `Confirmed ${formatLongDate(form.signoffs.discussed.at)}` : 'Not yet' }}</dd>
                </div>
                <div><dt class="text-xs font-medium uppercase tracking-wide text-text-muted">Rows</dt><dd class="mt-0.5 text-text">{{ form.rows }}</dd></div>
            </dl>
            <div class="mt-5"><WorkflowStepper :kind="form.kind" :status="form.status" :accomplishment="acc.status" :committed="!!form.signoffs.commit" :discussed="!!form.signoffs.discussed" /></div>
        </section>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <Card>
                    <FormTable :form="form" :can-suggest="form.can.approve" @suggest="suggest" />
                    <div v-if="form.data.comments" class="mt-6 rounded-md bg-surface-muted p-3 text-sm">
                        <p class="mb-1 font-medium text-text">Comments and recommendations</p>
                        <p class="whitespace-pre-line text-text-muted">{{ form.data.comments }}</p>
                    </div>
                </Card>
            </div>

            <div class="space-y-6">
                <!-- What you can do -->
                <Card title="Actions" icon="cog">
                    <div class="flex flex-col gap-2">
                        <Button v-if="form.can.commit" variant="success" @click="act('commit', { title: 'Commit to these targets?', text: 'You agree to deliver them and to be rated on them for this period.', confirmText: 'I commit' })">Commit to these targets</Button>
                        <Button v-if="form.can.acknowledge" variant="success" @click="act('acknowledge', { title: 'Confirm the discussion?', text: 'You confirm your supervisor discussed the assessment of your performance with you.', confirmText: 'Confirm' })">Confirm the assessment was discussed with me</Button>
                        <Button v-if="form.can.submit" @click="act('submit', { title: 'Submit for approval?', text: 'You cannot edit it while it is with your reviewer.', confirmText: 'Submit' })">Submit for approval</Button>
                        <Button v-if="acc.can.submitAccomplishment" @click="act('accomplishment/submit', { title: 'Submit accomplishments?', text: 'You cannot edit them while your reviewer has them.', confirmText: 'Submit' })">Submit accomplishments</Button>
                        <Button v-if="acc.can.approveAccomplishment" variant="success" @click="openApprove('accomplishment')">Approve accomplishments</Button>
                        <Button v-if="acc.can.returnAccomplishment" variant="outline" @click="openReturn('accomplishment')">Return accomplishments</Button>
                        <Button v-if="form.can.approve" variant="success" @click="openApprove('plan')">Approve</Button>
                        <Button v-if="form.can.return" variant="outline" @click="openReturn('plan')">Return for revision</Button>
                        <Button v-if="form.can.cascade" @click="act('cascade', { title: 'Cascade this form?', text: 'Everyone named in a row gets a draft of their own form. You can then only push changes with Recascade.', confirmText: 'Cascade' })">Cascade</Button>
                        <Button v-if="form.can.recascade" variant="outline" @click="act('recascade', { title: 'Push changes down?', text: 'Updates the cascaded forms that have not been edited away from your values.', confirmText: 'Recascade' })">Recascade</Button>
                        <Button v-if="form.can.complete" variant="outline" @click="act('complete', { title: 'Mark as completed?', confirmText: 'Complete' })">Mark completed</Button>
                        <Button v-if="form.can_copy" variant="outline" @click="copying = true">Copy as new draft</Button>
                        <Button v-if="form.can.restore" variant="outline" @click="act('restore')">Restore</Button>
                        <Button v-if="form.can.archive" variant="ghost" @click="archive">Archive</Button>
                        <p v-if="nothingToDo" class="text-sm text-text-muted">Nothing for you to do on this form.</p>
                    </div>
                </Card>

                <!-- The rating -->
                <Card v-if="form.rating.average !== null" title="Rating" icon="chartBar">
                    <div class="mb-4 flex items-end justify-between gap-3">
                        <p class="text-4xl font-semibold leading-none text-text">{{ form.rating.average }}</p>
                        <p class="text-right text-sm font-medium text-text">{{ form.rating.adjectival }}<span class="block text-xs font-normal text-text-muted">out of 5</span></p>
                    </div>
                    <ProgressBar :value="form.rating.average" :max="5" :tone="ratingTone(form.rating.average)" show-label label="Final average rating" class="mb-5" />
                    <ul class="space-y-3">
                        <li v-for="fn in form.rating.by_function.filter((x) => x.rows)" :key="fn.key">
                            <div class="mb-1 flex justify-between text-xs">
                                <span class="text-text">{{ fn.name }}<span v-if="fn.weight !== null" class="text-text-muted"> · {{ Math.round(fn.weight * 100) }}%</span></span>
                                <span class="font-medium text-text">{{ fn.average ?? '—' }}</span>
                            </div>
                            <ProgressBar :value="fn.average ?? 0" :max="5" :tone="ratingTone(fn.average ?? 0)" label="" />
                        </li>
                    </ul>
                </Card>

                <!-- Professional development plan (SPMS Annex K) for a final rating below Satisfactory -->
                <Card v-if="form.development_plan.needed || form.development_plan.plan" title="Development plan" icon="clipboard">
                    <Alert v-if="form.development_plan.needed && !form.development_plan.plan" tone="warning" class="mb-3">
                        The final rating is below Satisfactory, so a professional development plan is required<template v-if="form.development_plan.due"> by {{ formatLongDate(form.development_plan.due) }}</template>.
                    </Alert>
                    <dl v-if="form.development_plan.plan" class="space-y-2 text-sm">
                        <div v-for="[label, key] in [['Aim', 'aim'], ['Objective', 'objective'], ['Task', 'task'], ['Outcome', 'outcome'], ['Next step', 'next_step'], ['Comments', 'comments']]" :key="key">
                            <template v-if="form.development_plan.plan[key]"><dt class="text-xs font-medium uppercase tracking-wide text-text-muted">{{ label }}</dt><dd class="whitespace-pre-line text-text">{{ form.development_plan.plan[key] }}</dd></template>
                        </div>
                        <div class="grid grid-cols-3 gap-2 border-t border-border pt-2 text-xs">
                            <div><dt class="text-text-muted">Target</dt><dd class="text-text">{{ formatLongDate(form.development_plan.plan.target_date) || '—' }}</dd></div>
                            <div><dt class="text-text-muted">Review</dt><dd class="text-text">{{ formatLongDate(form.development_plan.plan.review_date) || '—' }}</dd></div>
                            <div><dt class="text-text-muted">Achieved</dt><dd class="text-text">{{ formatLongDate(form.development_plan.plan.achieved_date) || '—' }}</dd></div>
                        </div>
                        <p v-if="form.development_plan.plan.notice_given_on" class="text-xs text-text-muted">Written notice given {{ formatLongDate(form.development_plan.plan.notice_given_on) }}.</p>
                    </dl>
                    <Button v-if="form.development_plan.can_manage" class="mt-3" variant="outline" size="sm" @click="planning = true">{{ form.development_plan.plan ? 'Edit the plan' : 'Prepare the plan' }}</Button>
                </Card>

                <Card v-if="form.children.length" title="Cascaded to" icon="users" :description="`${form.children.length} ${form.children.length === 1 ? 'form' : 'forms'}`">
                    <ul class="divide-y divide-border text-sm">
                        <li v-for="child in form.children" :key="child.id">
                            <Link :href="`/forms/${child.id}`" class="flex items-center gap-2 py-2 hover:bg-surface-muted/50">
                                <UserAvatar :name="child.owner" :photo-url="child.owner_photo_url" size="sm" />
                                <span class="min-w-0 grow truncate text-text">{{ child.owner }}</span>
                                <FormStatusBadge :status="child.status" :label="child.status_label" />
                            </Link>
                        </li>
                    </ul>
                </Card>

                <Card v-if="form.revisions.length" title="Activity" icon="clock">
                    <ActivityTimeline :events="form.revisions" />
                    <Link :href="`${base}/history`" class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">Open the full history <Icon name="chevronRight" size="sm" /></Link>
                </Card>
            </div>
        </div>

        <Modal :open="planning" title="Professional development plan" size="lg" @close="planning = false">
            <form class="space-y-4" @submit.prevent="savePlan">
                <ErrorSummary :errors="plan.errors" />
                <p class="text-sm text-text-muted">For an employee whose final rating is Unsatisfactory or Poor. Discuss it with them within one month of the end of the rating period, and monitor their progress.</p>
                <FormGroup id="dp-aim" label="Aim" :error="plan.errors.aim"><Textarea id="dp-aim" v-model="plan.aim" :rows="2" :maxlength="2000" /></FormGroup>
                <FormGroup id="dp-objective" label="Objective" :error="plan.errors.objective"><Textarea id="dp-objective" v-model="plan.objective" :rows="2" :maxlength="2000" /></FormGroup>
                <div class="grid gap-4 sm:grid-cols-3">
                    <TextInput id="dp-target" v-model="plan.target_date" label="Target date" type="date" :error="plan.errors.target_date" />
                    <TextInput id="dp-review" v-model="plan.review_date" label="Review date" type="date" :error="plan.errors.review_date" />
                    <TextInput id="dp-achieved" v-model="plan.achieved_date" label="Achieved date" type="date" :error="plan.errors.achieved_date" />
                </div>
                <FormGroup id="dp-task" label="Task" :error="plan.errors.task"><Textarea id="dp-task" v-model="plan.task" :rows="3" :maxlength="2000" /></FormGroup>
                <FormGroup id="dp-outcome" label="Outcome" :error="plan.errors.outcome"><Textarea id="dp-outcome" v-model="plan.outcome" :rows="2" :maxlength="2000" /></FormGroup>
                <FormGroup id="dp-next" label="Next step" :error="plan.errors.next_step"><Textarea id="dp-next" v-model="plan.next_step" :rows="2" :maxlength="2000" /></FormGroup>
                <FormGroup id="dp-comments" label="Comments" :error="plan.errors.comments"><Textarea id="dp-comments" v-model="plan.comments" :rows="2" :maxlength="2000" /></FormGroup>
                <TextInput id="dp-notice" v-model="plan.notice_given_on" label="Written notice given on" type="date" helper-text="The notice that a succeeding Unsatisfactory (or a Poor) rating may warrant separation from the service." :error="plan.errors.notice_given_on" />
                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="planning = false">Cancel</Button>
                    <Button type="submit" :disabled="plan.processing">Save plan</Button>
                </div>
            </form>
        </Modal>

        <Modal :open="copying" title="Copy as a new draft" @close="copying = false">
            <form class="space-y-4" @submit.prevent="submitCopy">
                <FormGroup id="copy-mode" label="What to copy"><Select id="copy-mode" v-model="copy.mode" :options="copyModes" /></FormGroup>
                <FormGroup id="copy-period" label="Period of the new form" :error="copy.errors.period_name"><Select id="copy-period" v-model="copy.period_name" :options="periodOptions" /></FormGroup>
                <div v-if="copy.period_name === 'Custom'" class="grid grid-cols-2 gap-3">
                    <TextInput id="copy-start" v-model="copy.period_start" label="From" type="date" :error="copy.errors.period_start" />
                    <TextInput id="copy-end" v-model="copy.period_end" label="To" type="date" :error="copy.errors.period_end" />
                </div>
                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="copying = false">Cancel</Button>
                    <Button type="submit" :disabled="copy.processing">Copy</Button>
                </div>
            </form>
        </Modal>

        <Modal :open="approving" :title="phase === 'accomplishment' ? 'Approve the accomplishments' : 'Approve this form'" tone="success" @close="approving = false">
            <form class="space-y-4" @submit.prevent="submitApprove">
                <FormGroup id="approve-comments" label="Comments (optional)" :error="approve.errors.comments"><Textarea id="approve-comments" v-model="approve.comments" :rows="4" :maxlength="2000" /></FormGroup>
                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="approving = false">Cancel</Button>
                    <Button type="submit" variant="success" :disabled="approve.processing">Approve</Button>
                </div>
            </form>
        </Modal>

        <Modal :open="returning" :title="phase === 'accomplishment' ? 'Return the accomplishments' : 'Return for revision'" tone="danger" @close="returning = false">
            <form class="space-y-4" @submit.prevent="submitReturn">
                <FormGroup id="return-reason" label="What needs to change?" required :error="giveBack.errors.reason"><Textarea id="return-reason" v-model="giveBack.reason" :rows="4" :maxlength="2000" required /></FormGroup>
                <div class="flex justify-end gap-2">
                    <Button variant="secondary" @click="returning = false">Cancel</Button>
                    <Button type="submit" variant="danger" :disabled="giveBack.processing">Return</Button>
                </div>
            </form>
        </Modal>
    </StaffLayout>
</template>
