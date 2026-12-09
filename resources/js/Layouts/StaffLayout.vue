<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppShell from '@cscro8/ui/Layouts/AppShell.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import UserMenu from '../Components/Navigation/UserMenu.vue';
import { focusFirstErrorAfterInvalidSubmits } from '@cscro8/ui/Utils/focusFirstError.js';
import { useAuthorization } from '../Composables/useAuthorization';

/**
 * The staff shell: the shared AppShell (@cscro8/ui) that IMIS runs on, filled
 * with IPCRS's brand, notifications bell, account menu and menu. The navy
 * sidebar docks on desktop (open until the person closes it, remembered per
 * browser) and overlays on smaller screens; its groups always show their
 * links, with counts from the server's `badges`.
 * Server flash messages show as toasts (DialogHost, mounted in app.js).
 */
const navItems = [
    { label: 'Dashboard', href: '/dashboard', icon: 'home' },
    {
        group: 'My Performance',
        icon: 'user',
        static: true,
        items: [
            { label: 'My forms', href: '/forms/mine', icon: 'documentText' },
            { label: 'Notifications', href: '/notifications', icon: 'bell', badge: 'notifications' },
        ],
    },
    {
        group: 'Review and Monitoring',
        icon: 'users',
        static: true,
        items: [
            { label: 'For my review', href: '/forms/review', icon: 'checkCircle', badge: 'reviews', permission: 'review' },
            { label: 'All forms', href: '/forms/monitor', icon: 'chartBar', permission: 'monitor' },
            { label: 'Coaching journal', href: '/journal', icon: 'clipboard', permission: 'review' },
            { label: 'Summary of ratings', href: '/reports/ratings', icon: 'documentText', permission: 'ratings' },
        ],
    },
    {
        group: 'System Administration',
        icon: 'shield',
        static: true,
        items: [
            { label: 'Form templates', href: '/admin/templates', icon: 'cog', permission: 'administer' },
            { label: 'Summary of Standards', href: '/admin/standards', icon: 'clipboard', permission: 'administer' },
            { label: 'Functions and weights', href: '/admin/functions', icon: 'chartBar', permission: 'administer' },
        ],
    },
];

// Not a CSS asset: served as is from public/.
const logo = '/images/csc-logo.png';

const page = usePage();
const { can, canAny } = useAuthorization();

/** Who may see an entry. UX only: every route authorizes on its own. */
const isPermitted = (item) => {
    if (!item.permission) {
        return true;
    }

    return Array.isArray(item.permission) ? canAny(item.permission) : can(item.permission);
};

let removeErrorFocus;
onMounted(() => (removeErrorFocus = focusFirstErrorAfterInvalidSubmits()));
onBeforeUnmount(() => removeErrorFocus?.());

const unread = computed(() => page.props.badges?.notifications ?? 0);
const nav = computed(() => ({ isPermitted, badges: page.props.badges ?? {}, storageKey: 'ipcrs.nav-open' }));
</script>

<template>
    <AppShell :nav-items="navItems" variant="portal" storage-key="ipcrs.sidebar-open" default-open :nav="nav">
        <template #brand>
            <img :src="logo" alt="CSC" class="h-9 w-auto" />
            <span class="leading-tight">
                <span class="block text-lg font-semibold text-link">IPCRS</span>
                <span class="hidden text-xs text-text-muted sm:block">Performance Commitment &amp; Review</span>
            </span>
        </template>

        <template #actions>
            <Link
                href="/notifications"
                class="relative rounded-md p-2 text-text hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                :aria-label="unread ? `Notifications, ${unread} unread` : 'Notifications'"
            >
                <Icon name="bell" size="md" />
                <span
                    v-if="unread"
                    class="absolute top-0.5 right-0.5 flex min-h-4 min-w-4 items-center justify-center rounded-full bg-danger px-1 text-2xs leading-none text-white"
                >
                    {{ unread > 99 ? '99+' : unread }}
                </span>
            </Link>
            <UserMenu v-if="page.props.auth.user" :user="page.props.auth.user" />
        </template>

        <template #sidebar-footer>
            <div class="px-3 text-xs leading-relaxed text-white/70">
                <p class="font-medium">IPCRS</p>
                <p>CSC Regional Office VIII</p>
            </div>
        </template>

        <slot />
    </AppShell>
</template>
