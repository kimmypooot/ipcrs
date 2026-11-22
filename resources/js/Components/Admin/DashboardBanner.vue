<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import OrbitCircles from '@cscro8/ui/Components/UI/OrbitCircles.vue';
import UserAvatar from '@cscro8/ui/Components/UI/UserAvatar.vue';

/**
 * The welcome banner atop a dashboard, as in the IMIS admin and HR
 * dashboards: orbiting circles on navy, an area badge, a greeting, the date
 * and a clock. Quick actions go in the `actions` slot; a line that needs
 * the person's attention goes in the `notice` slot, under the banner.
 */
defineProps({
    badge: { type: String, required: true },
    badgeIcon: { type: String, default: 'shield' },
    subtitle: { type: String, default: null },
});

const page = usePage();
const user = computed(() => page.props.auth.user);

const now = ref(new Date());
let clock;
onMounted(() => (clock = window.setInterval(() => (now.value = new Date()), 30000)));
onBeforeUnmount(() => window.clearInterval(clock));

const dateText = computed(() => now.value.toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric', timeZone: 'Asia/Manila' }));
const timeText = computed(() => now.value.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Manila' }));
</script>

<template>
    <section class="relative mb-6 overflow-hidden rounded-lg bg-primary text-white">
        <OrbitCircles />

        <div class="relative z-10 flex flex-wrap items-center justify-between gap-4 px-6 py-6">
            <div class="flex min-w-0 items-center gap-4">
                <UserAvatar :name="user?.name ?? ''" :photo-url="user?.photo_url" size="xl" class="shrink-0 ring-2 ring-white/40" />
                <div class="min-w-0">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold">
                    <Icon :name="badgeIcon" size="sm" />
                    {{ badge }}
                </span>
                <h1 class="mt-2 truncate text-xl font-semibold sm:text-2xl">Welcome back, {{ user?.name }}!</h1>
                <p v-if="subtitle" class="mt-0.5 text-sm text-white/80">{{ subtitle }}</p>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-white/80">
                    <Icon name="calendar" size="sm" />
                    {{ dateText }}
                    <span aria-hidden="true">·</span>
                    <Icon name="clock" size="sm" />
                    {{ timeText }}
                </p>
                </div>
            </div>
            <div v-if="$slots.actions" class="flex flex-wrap gap-2">
                <slot name="actions" />
            </div>
        </div>

        <p v-if="$slots.notice" class="relative z-10 flex items-center gap-2 border-t border-white/20 bg-black/10 px-6 py-2.5 text-sm">
            <Icon name="info" size="sm" class="shrink-0" />
            <slot name="notice" />
        </p>
    </section>
</template>
