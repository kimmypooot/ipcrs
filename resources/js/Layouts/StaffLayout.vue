<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../Components/UI/Icon.vue';
import SidebarNav from '../Components/Navigation/SidebarNav.vue';
import UserMenu from '../Components/Navigation/UserMenu.vue';

/**
 * The staff shell, after IMIS's AppShell in its admin variant: a fixed top
 * bar (menu toggle, logo, account menu) and a white sidebar that docks on
 * desktop (remembered per browser) and overlays on smaller screens.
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

const STORAGE_KEY = 'ipcrs.sidebar-open';
const DESKTOP_QUERY = '(min-width: 1024px)';
// Not a CSS asset: served as is from public/.
const logo = '/images/csc-logo.png';

const page = usePage();
const sidebarOpen = ref(false);
const isDesktop = ref(false);
const menuButtonRef = ref(null);
const sidebarRef = ref(null);

const readPreference = () => {
    try {
        return window.localStorage.getItem(STORAGE_KEY) !== '0';
    } catch {
        return true;
    }
};

const savePreference = (open) => {
    try {
        window.localStorage.setItem(STORAGE_KEY, open ? '1' : '0');
    } catch {
        // Storage unavailable; the toggle still works for this page.
    }
};

const setSidebar = async (open) => {
    sidebarOpen.value = open;

    if (isDesktop.value) {
        savePreference(open);

        return;
    }

    await nextTick();
    if (open) {
        sidebarRef.value?.querySelector('a')?.focus();
    } else {
        menuButtonRef.value?.focus();
    }
};

const onKeydown = (event) => {
    if (event.key === 'Escape' && sidebarOpen.value && !isDesktop.value) {
        setSidebar(false);
    }
};

let mediaQuery;
let removeNavigateListener;
let badgeTimer;

// The sidebar counts (new requests) are refreshed on their own while the tab is in view.
const BADGE_REFRESH_MS = 30000;

const onMediaChange = () => {
    isDesktop.value = mediaQuery.matches;
    sidebarOpen.value = isDesktop.value ? readPreference() : false;
};

onMounted(() => {
    mediaQuery = window.matchMedia(DESKTOP_QUERY);
    onMediaChange();
    mediaQuery.addEventListener('change', onMediaChange);
    removeNavigateListener = router.on('navigate', () => {
        if (!isDesktop.value) sidebarOpen.value = false;
    });
    badgeTimer = window.setInterval(() => {
        if (!document.hidden) router.reload({ only: ['badges'] });
    }, BADGE_REFRESH_MS);
});

onBeforeUnmount(() => {
    mediaQuery?.removeEventListener('change', onMediaChange);
    removeNavigateListener?.();
    window.clearInterval(badgeTimer);
});
</script>

<template>
    <div class="min-h-screen bg-surface-muted" @keydown="onKeydown">
        <a
            href="#main-content"
            class="sr-only z-50 rounded-md bg-surface px-4 py-2 text-sm font-medium text-primary shadow-sm focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:outline-none focus:ring-2 focus:ring-focus-ring"
        >
            Skip to main content
        </a>

        <header class="fixed inset-x-0 top-0 z-40 flex h-16 items-center gap-2 border-b border-border bg-surface px-3 sm:px-4">
            <button
                ref="menuButtonRef"
                type="button"
                class="rounded-md p-2 text-text hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                :aria-label="sidebarOpen ? 'Hide navigation menu' : 'Show navigation menu'"
                aria-controls="app-sidebar"
                :aria-expanded="sidebarOpen"
                @click="setSidebar(!sidebarOpen)"
            >
                <Icon name="menu" size="md" />
            </button>

            <Link
                href="/dashboard"
                class="flex items-center gap-2 rounded-md pr-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
            >
                <img :src="logo" alt="CSC" class="h-9 w-auto" />
                <span class="leading-tight">
                    <span class="block text-lg font-semibold text-primary">IPCRS</span>
                    <span class="hidden text-xs text-text-muted sm:block">Performance Commitment &amp; Review</span>
                </span>
            </Link>

            <div class="ml-auto flex items-center gap-1">
                <Link
                    href="/notifications"
                    class="relative rounded-md p-2 text-text hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                    :aria-label="page.props.badges?.notifications ? `Notifications, ${page.props.badges.notifications} unread` : 'Notifications'"
                >
                    <Icon name="bell" size="md" />
                    <span
                        v-if="page.props.badges?.notifications"
                        class="absolute right-0.5 top-0.5 flex min-h-4 min-w-4 items-center justify-center rounded-full bg-danger px-1 text-[0.65rem] leading-none text-white"
                    >
                        {{ page.props.badges.notifications > 99 ? '99+' : page.props.badges.notifications }}
                    </span>
                </Link>
                <UserMenu v-if="page.props.auth.user" :user="page.props.auth.user" />
            </div>
        </header>

        <div
            v-if="sidebarOpen && !isDesktop"
            class="fixed inset-0 top-16 z-30 bg-text/50"
            aria-hidden="true"
            @click="setSidebar(false)"
        />

        <aside
            id="app-sidebar"
            ref="sidebarRef"
            class="fixed bottom-0 left-0 top-16 z-30 flex w-64 flex-col border-r border-border bg-surface text-text shadow-sm transition-transform duration-200 motion-reduce:transition-none"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
            :role="isDesktop ? undefined : 'dialog'"
            :aria-modal="isDesktop ? undefined : sidebarOpen"
            aria-label="Navigation menu"
            :inert="!sidebarOpen"
        >
            <div class="min-h-0 flex-1 overflow-y-auto py-4">
                <SidebarNav :items="navItems" variant="admin" />
            </div>

            <footer class="shrink-0 border-t border-border px-6 py-3 text-xs leading-relaxed text-text-muted">
                <p class="font-normal">IPCRS</p>
                <p>CSC Regional Office VIII</p>
            </footer>
        </aside>

        <div
            class="flex min-h-screen flex-col pt-16 transition-[padding] duration-200 motion-reduce:transition-none"
            :class="{ 'lg:pl-64': sidebarOpen }"
        >
            <main id="main-content" tabindex="-1" class="flex-1 px-4 py-6 focus:outline-none sm:px-6 lg:px-8">
                <slot />
            </main>
        </div>
    </div>
</template>
