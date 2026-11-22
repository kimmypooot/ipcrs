<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';

// IPCRS has no sign-in form: staff open it from IMIS. Refused sign-ins and
// sign-outs land here with the reason. Styled like IMIS's sign-in page
// (AuthLayout): the regional office facade under a navy wash,
// the agency logos, and a card on a light panel.
defineProps({
    imisUrl: { type: String, default: null },
});

const page = usePage();
const logo = '/images/csc-logo.png';
const background = '/images/brand/cscbg_facade.jpeg';
const agencyLogos = [
    { src: logo, alt: 'Civil Service Commission' },
    { src: '/images/brand/bagong_pilipinas.png', alt: 'Bagong Pilipinas' },
    { src: '/images/brand/lingkod_bayani.png', alt: 'Lingkod Bayani' },
];
const features = [
    { icon: 'clipboard', title: 'Plan and commit', text: 'OPCR, DPCR, FOPCR and IPCR cascaded office to staff.' },
    { icon: 'chartBar', title: 'Monitor and rate', text: 'Accomplishments rated on the CSC 1 to 5 scale.' },
    { icon: 'shield', title: 'Review and approve', text: 'Every move recorded, every form printable as filed.' },
];
const steps = ['Open IMIS', 'Choose PMS', 'You are in'];
const year = new Date().getFullYear();
</script>

<template>
    <Head title="Sign in" />

    <div class="flex min-h-dvh flex-col bg-surface lg:grid lg:grid-cols-2">
        <!-- Brand panel (desktop only; decorative) -->
        <div
            class="relative hidden overflow-hidden bg-csc-blue bg-cover bg-center px-10 py-10 text-white lg:flex lg:flex-col lg:items-center lg:justify-center"
            :style="{ backgroundImage: `url('${background}')` }"
            aria-hidden="true"
        >
            <div class="absolute inset-0 bg-linear-to-br from-csc-blue-dark/95 via-csc-blue/90 to-csc-blue-light/85" />

            <div class="relative z-10 flex w-full max-w-md flex-col items-center text-center">
                <div class="flex items-center justify-center gap-6">
                    <img
                        v-for="item in agencyLogos"
                        :key="item.src"
                        :src="item.src"
                        alt=""
                        class="h-20 w-auto select-none drop-shadow-lg"
                        draggable="false"
                    />
                </div>
                <div class="my-6 h-0.5 w-10 rounded bg-white/25" />
                <p class="text-[1.65rem] leading-snug font-bold tracking-tight">
                    Individual Performance<br />Commitment and Review
                </p>
                <p class="mt-4 text-sm leading-relaxed text-white/75">
                    The Strategic Performance Management System of the Civil Service Commission Regional Office VIII,
                    from the office's commitments down to each employee's rating.
                </p>

                <ul class="mt-8 w-full space-y-3 text-left">
                    <li
                        v-for="feature in features"
                        :key="feature.title"
                        class="flex items-start gap-3 rounded-xl border border-white/15 bg-white/10 px-4 py-3 backdrop-blur-sm"
                    >
                        <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/15">
                            <Icon :name="feature.icon" size="sm" />
                        </span>
                        <span>
                            <span class="block text-sm font-semibold">{{ feature.title }}</span>
                            <span class="block text-xs leading-relaxed text-white/70">{{ feature.text }}</span>
                        </span>
                    </li>
                </ul>
            </div>

            <p class="absolute inset-x-0 bottom-8 z-10 text-center text-[0.66rem] tracking-widest text-white/50 uppercase">
                Civil Service Commission Regional Office VIII
            </p>
        </div>

        <!-- Form panel -->
        <main class="relative flex flex-1 items-center justify-center overflow-hidden bg-surface-muted px-4 py-8 sm:px-6 lg:p-10">
            <div class="pointer-events-none absolute -top-24 -right-24 h-72 w-72 rounded-full bg-csc-blue/5" aria-hidden="true" />
            <div class="pointer-events-none absolute -bottom-28 -left-20 h-64 w-64 rounded-full bg-csc-red/5" aria-hidden="true" />

            <div class="signin-card relative w-full max-w-md">
                <div class="overflow-hidden rounded-2xl border border-border bg-surface shadow-lg">
                    <div class="h-1.5 bg-linear-to-r from-csc-blue via-csc-blue-light to-csc-red" />

                    <div class="px-6 py-8 sm:px-10">
                        <!-- Agency logos live in the brand panel on desktop -->
                        <div class="mb-5 flex items-center justify-center gap-5 border-b border-border pb-5 lg:hidden">
                            <img
                                v-for="item in agencyLogos"
                                :key="item.src"
                                :src="item.src"
                                :alt="item.alt"
                                class="pointer-events-none h-9 w-auto select-none"
                                draggable="false"
                            />
                        </div>

                        <div class="mb-6 flex items-center gap-4">
                            <img :src="logo" alt="" class="h-11 w-auto shrink-0 select-none" draggable="false" />
                            <div>
                                <p class="text-base leading-snug font-semibold text-primary">IPCRS</p>
                                <p class="text-xs text-text-muted">Civil Service Commission Regional Office VIII</p>
                            </div>
                        </div>

                        <Alert v-if="page.props.flash.error" tone="danger" class="mb-5">
                            {{ page.props.flash.error }}
                        </Alert>
                        <Alert v-else-if="page.props.flash.status" tone="success" class="mb-5">
                            {{ page.props.flash.status }}
                        </Alert>

                        <div class="mb-5 text-center">
                            <span class="inline-flex items-center gap-2 rounded-full bg-info-bg px-4 py-1.5 text-xs font-medium text-primary">
                                <Icon name="shield" size="sm" />
                                Secure single sign-on
                            </span>
                        </div>

                        <h1 class="text-center text-xl font-semibold text-text">Sign in through IMIS</h1>
                        <p class="mt-2 text-center text-sm text-text-muted">
                            IPCRS has no separate password. Open it from your IMIS portal, under the systems you have
                            access to.
                        </p>

                        <ol class="mt-6 flex items-center justify-between gap-2" aria-label="How to sign in">
                            <template v-for="(step, index) in steps" :key="step">
                                <li class="flex flex-1 flex-col items-center gap-1.5 text-center">
                                    <span
                                        class="flex h-8 w-8 items-center justify-center rounded-full bg-info-bg text-sm font-semibold text-primary ring-1 ring-info-border"
                                    >
                                        {{ index + 1 }}
                                    </span>
                                    <span class="text-xs text-text-muted">{{ step }}</span>
                                </li>
                                <li v-if="index < steps.length - 1" class="mb-5 h-px w-6 shrink-0 bg-border" aria-hidden="true" />
                            </template>
                        </ol>

                        <Button v-if="imisUrl" :href="imisUrl" external class="mt-7 w-full justify-center">
                            <Icon name="externalLink" size="sm" class="mr-2" />
                            Go to IMIS
                        </Button>

                        <p class="mt-8 text-center text-xs text-text-muted">CSC RO VIII &copy; {{ year }}</p>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .signin-card {
        animation: signin-rise 0.5s ease-out both;
    }
}

@keyframes signin-rise {
    from {
        opacity: 0;
        transform: translateY(12px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}
</style>
