<script setup>
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Pagination from '@cscro8/ui/Components/UI/Pagination.vue';
import FilterButtons from '@cscro8/ui/Components/UI/FilterButtons.vue';
import { relativeTime } from '@/Utils/relative.js';

const props = defineProps({
    notifications: { type: Object, required: true },
    unreadOnly: { type: Boolean, default: false },
    unreadCount: { type: Number, default: 0 },
});

const open = (id) => router.post(`/notifications/${id}/read`);
const readAll = () => router.post('/notifications/read-all', {}, { preserveScroll: true });
const show = (value) => router.get('/notifications', value === 'unread' ? { unread: 1 } : {}, { preserveState: true, replace: true });

const options = computed(() => [
    { value: 'all', label: 'All' },
    { value: 'unread', label: 'Unread', count: props.unreadCount },
]);

const look = (type) => {
    if (type.includes('returned')) return { icon: 'exclamation', chip: 'bg-danger-bg text-danger' };
    if (type.includes('approved') || type === 'completed') return { icon: 'checkCircle', chip: 'bg-success-bg text-success' };
    if (type.includes('submitted')) return { icon: 'upload', chip: 'bg-warning-bg text-warning' };
    if (type === 'cascaded') return { icon: 'users', chip: 'bg-info-bg text-info' };

    return { icon: 'bell', chip: 'bg-surface-muted text-text-muted' };
};

// Grouped by the day they arrived, newest first.
const dayLabel = (iso) => {
    const day = new Date(iso);
    const startOf = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
    const diff = Math.round((startOf(new Date()) - startOf(day)) / 86400000);

    if (diff === 0) return 'Today';
    if (diff === 1) return 'Yesterday';

    return day.toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric', timeZone: 'Asia/Manila' });
};

const groups = computed(() => {
    const out = [];

    props.notifications.data.forEach((n) => {
        const label = dayLabel(n.created_at);
        const last = out.at(-1);

        last?.label === label ? last.items.push(n) : out.push({ label, items: [n] });
    });

    return out;
});
</script>

<template>
    <Head title="Notifications" />

    <StaffLayout>
        <PageHeader
            title="Notifications"
            description="What happened to the forms you own or review."
            :breadcrumbs="[{ label: 'Dashboard', href: '/dashboard' }, { label: 'Notifications' }]"
        >
            <template #actions><Button variant="outline" :disabled="!unreadCount" @click="readAll">Mark all read</Button></template>
        </PageHeader>

        <Card>
            <FilterButtons variant="pills" :model-value="unreadOnly ? 'unread' : 'all'" :options="options" label="Show" class="mb-5" @update:model-value="show" />

            <EmptyState
                v-if="!notifications.data.length"
                :title="unreadOnly ? 'You are all caught up' : 'Nothing yet'"
                :description="unreadOnly ? 'No unread notifications.' : 'You will be told here when a form is submitted, returned or approved.'"
                icon="bell"
            />

            <div v-else class="space-y-6">
                <section v-for="g in groups" :key="g.label">
                    <h2 class="mb-2 text-xs font-medium uppercase tracking-wide text-text-muted">{{ g.label }}</h2>
                    <ul class="divide-y divide-border rounded-md border border-border">
                        <li v-for="n in g.items" :key="n.id">
                            <button type="button" class="flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-info-bg/40" :class="{ 'bg-info-bg/20': !n.read }" @click="open(n.id)">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full" :class="look(n.type).chip" aria-hidden="true"><Icon :name="look(n.type).icon" size="sm" /></span>
                                <span class="min-w-0 grow">
                                    <span class="block text-sm" :class="n.read ? 'text-text-muted' : 'font-medium text-text'">{{ n.message }}</span>
                                    <span class="block text-xs text-text-muted">{{ relativeTime(n.created_at) }}</span>
                                </span>
                                <span v-if="!n.read" class="mt-2 h-2 w-2 shrink-0 rounded-full bg-primary" aria-label="Unread" />
                            </button>
                        </li>
                    </ul>
                </section>
            </div>

            <Pagination :prev-url="notifications.prev_page_url" :next-url="notifications.next_page_url" :current-page="notifications.current_page" :last-page="notifications.last_page" />
        </Card>
    </StaffLayout>
</template>
