<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { CheckBadgeIcon, ExclamationCircleIcon, CalendarDaysIcon, LockClosedIcon } from '@heroicons/vue/24/outline';
import Layout from '@/Layouts/Layout.vue';
import DeleteUserForm from '@/Pages/Profile/Partials/DeleteUserForm.vue';
import LogoutOtherBrowserSessionsForm from '@/Pages/Profile/Partials/LogoutOtherBrowserSessionsForm.vue';
import TwoFactorAuthenticationForm from '@/Pages/Profile/Partials/TwoFactorAuthenticationForm.vue';
import UpdatePasswordForm from '@/Pages/Profile/Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from '@/Pages/Profile/Partials/UpdateProfileInformationForm.vue';
import UpdateImageForm from '@/Pages/Profile/Partials/UpdateImageForm.vue';
import UpdateDocumentsForm from '@/Pages/Profile/Partials/UpdateDocumentsForm.vue';
import UpdateDpaForm from '@/Pages/Profile/Partials/UpdateDpaForm.vue';
import UpdateBusinessProfileForm from '@/Pages/Profile/Partials/UpdateBusinessProfileForm.vue';

defineProps({
    confirmsTwoFactorAuthentication: Boolean,
    sessions: Array,
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const isDemo = computed(() => page.props.isDemo);

const initials = computed(() => user.value.name.split(' ').map(part => part[0]).slice(0, 2).join('').toUpperCase());

const memberSince = computed(() => new Date(user.value.created_at).toLocaleDateString('de-AT', { month: 'long', year: 'numeric' }));
</script>

<template>
    <Layout title="Profil">
        <div class="mx-auto max-w-6xl space-y-6">

            <!-- Profile header -->
            <section class="card relative overflow-hidden p-6 sm:p-8">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="absolute -top-24 -left-16 h-64 w-64 rounded-full bg-primary-500/20 blur-[90px]"></div>
                    <div class="absolute -bottom-24 right-10 h-56 w-56 rounded-full bg-accent/10 blur-[90px]"></div>
                </div>

                <div class="relative flex flex-col items-start gap-5 sm:flex-row sm:items-center">
                    <!-- Avatar with brand gradient ring -->
                    <div class="rounded-full bg-linear-to-br from-primary-400 via-primary-500 to-accent p-[3px] shadow-[0_0_40px_-8px_rgba(31,173,174,0.8)]">
                        <img v-if="$page.props.jetstream.managesProfilePhotos && user.profile_photo_path" :src="user.profile_photo_url" :alt="user.name" class="size-20 rounded-full object-cover">
                        <div v-else class="flex size-20 items-center justify-center rounded-full bg-white font-display text-2xl font-bold text-primary-600 dark:bg-gray-950 dark:text-primary-300">
                            {{ initials }}
                        </div>
                    </div>

                    <div class="min-w-0">
                        <h2 class="truncate font-display text-2xl font-bold tracking-tight text-gray-900 sm:text-3xl dark:text-white">{{ user.name }}</h2>
                        <p class="truncate text-sm text-gray-500 dark:text-gray-400">{{ user.email }}</p>

                        <div class="mt-3 flex flex-wrap gap-2">
                            <span v-if="user.email_verified_at" class="inline-flex items-center gap-1.5 rounded-full bg-primary-500/10 px-2.5 py-0.5 text-xs font-medium text-primary-700 ring-1 ring-inset ring-primary-500/30 dark:text-primary-300">
                                <CheckBadgeIcon class="h-3.5 w-3.5" />E-Mail bestätigt
                            </span>
                            <span v-else class="inline-flex items-center gap-1.5 rounded-full bg-accent/10 px-2.5 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-accent/40 dark:text-accent">
                                <ExclamationCircleIcon class="h-3.5 w-3.5" />E-Mail nicht bestätigt
                            </span>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-gray-500/10 px-2.5 py-0.5 text-xs font-medium text-gray-600 ring-1 ring-inset ring-gray-500/20 dark:text-gray-400">
                                <CalendarDaysIcon class="h-3.5 w-3.5" />Dabei seit {{ memberSince }}
                            </span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Demo account: everything below is read only (the server blocks changes too) -->
            <div v-if="isDemo" class="flex items-start gap-3 rounded-2xl bg-accent/[0.08] px-5 py-4 ring-1 ring-accent/30 ring-inset">
                <LockClosedIcon class="mt-0.5 h-5 w-5 shrink-0 text-accent" />
                <div class="text-sm">
                    <div class="font-semibold text-gray-900 dark:text-white">Demo-Modus – Profil ist schreibgeschützt</div>
                    <p class="mt-0.5 text-gray-600 dark:text-gray-400">Name, E-Mail, Passwort, Firmendaten und Logo kannst du ansehen, aber nicht ändern. Kunden, Rechnungen, Finanzen und alles andere darfst du gerne ausprobieren.</p>
                </div>
            </div>

            <fieldset :disabled="isDemo" class="space-y-6" :class="isDemo && 'pointer-events-none opacity-60 select-none'">
            <!-- Profile + password side by side -->
            <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                <UpdateProfileInformationForm v-if="$page.props.jetstream.canUpdateProfileInformation" :user="user" />
                <UpdatePasswordForm v-if="$page.props.jetstream.canUpdatePassword" />
            </div>

            <UpdateBusinessProfileForm :profile="$page.props.businessProfile" />

            <UpdateImageForm field="logo" :url="$page.props.logoUrl" title="Firmenlogo" noun="Logo"
                hint="Steht auf deinen Rechnungen und Angeboten. PNG, JPG oder WebP, max. 2 MB. Am besten mit transparentem Hintergrund."
                remove-message="Das Logo wird gelöscht und erscheint nicht mehr auf Rechnungen und Angeboten." />

            <UpdateImageForm field="logo_dark" :url="$page.props.logoDarkUrl" title="Logo für dunklen Modus" noun="Logo"
                hint="Dein Logo mit heller Schrift. E-Mail-Programme im Dunkelmodus (z. B. Outlook, Apple Mail) zeigen dann dieses statt dem normalen, damit es auf dunklem Hintergrund lesbar bleibt. PNG mit transparentem Hintergrund."
                remove-message="Das Logo für den dunklen Modus wird gelöscht. Mails zeigen dann auch im Dunkelmodus das normale Logo." />

            <UpdateImageForm field="signature" :url="$page.props.signatureUrl" title="Unterschrift" noun="Unterschrift"
                hint="Steht auf deinen Angeboten schon über „Unterschrift Auftragnehmer“. Ein Foto oder Scan auf weißem Papier reicht, PNG mit transparentem Hintergrund sieht am besten aus. Wird privat gespeichert."
                remove-message="Die Unterschrift wird gelöscht. Angebote zeigen dann wieder nur die leere Linie." />

            <UpdateDocumentsForm :documents="$page.props.documents" />

            <UpdateDpaForm :dpa="$page.props.dpa" />

            <TwoFactorAuthenticationForm
                v-if="$page.props.jetstream.canManageTwoFactorAuthentication"
                :requires-confirmation="confirmsTwoFactorAuthentication"
            />

            <LogoutOtherBrowserSessionsForm :sessions="sessions" />

            <DeleteUserForm v-if="$page.props.jetstream.hasAccountDeletionFeatures" />
            </fieldset>
        </div>
    </Layout>
</template>
