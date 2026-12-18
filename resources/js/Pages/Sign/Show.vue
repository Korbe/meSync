<script setup>
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import {
    CheckCircleIcon, DocumentTextIcon, ScaleIcon, ShieldCheckIcon, LockClosedIcon, ArrowDownTrayIcon,
    ClockIcon, XCircleIcon, ExclamationTriangleIcon, DevicePhoneMobileIcon, EnvelopeIcon, PhoneIcon, GlobeAltIcon,
} from '@heroicons/vue/24/outline';
import VSignaturePad from '@/components/VSignaturePad.vue';
import { formatDate, formatMoney } from '@/utils/format';

/*
 * Signing page behind the QR code / link on the offer, for the customer (no login).
 */

const props = defineProps({
    token: String,
    state: String,           // sign | confirm | done | declined | expired | withdrawn | locked
    onsite: Boolean,
    business: Object,
    offer: Object,
    expires: String,
    links: Object,
    dpa: Object,
    consent: String,
    done: Object,
});

const form = useForm({
    decision: 'accept',
    signer_name: '',
    signer_role: '',
    consent: false,
    signature: null,
    reason: '',
    onsite: props.onsite,
});

const declining = ref(false);
const confirm = computed(() => props.state === 'confirm');
const open = computed(() => ['sign', 'confirm'].includes(props.state));
const accent = computed(() => props.business.color || '#1fadae');

const submit = () => {
    form.decision = 'accept';
    form.post(route('sign.store', props.token), { preserveScroll: true });
};

const decline = () => {
    form.decision = 'decline';
    form.post(route('sign.store', props.token), { preserveScroll: true });
};

const decidedAt = computed(() => props.done?.decided_at
    ? new Date(props.done.decided_at).toLocaleString('de-AT', { dateStyle: 'medium', timeStyle: 'short' })
    : '');

const documents = computed(() => [
    { label: `Angebot ${props.offer.number}`, hint: 'PDF', href: props.links.offer, icon: DocumentTextIcon },
    props.links.terms && { label: 'Allgemeine Geschäftsbedingungen', hint: 'AGB', href: props.links.terms, icon: ScaleIcon },
    props.links.dpa && { label: 'Auftragsverarbeitungsvertrag', hint: 'AVV · wird mitunterschrieben', href: props.links.dpa, icon: ShieldCheckIcon },
    props.links.privacy && { label: 'Datenschutzerklärung', hint: 'zur Information', href: props.links.privacy, icon: LockClosedIcon },
].filter(Boolean));
</script>

<template>
    <!-- " · " keeps the title free of the app name (see app.js) -->
    <Head :title="`Angebot ${offer.number} · ${business.name}`" />

    <div class="min-h-screen bg-gray-50 text-gray-800" :style="{ '--accent': accent }">
        <div class="h-1.5 w-full" :style="{ background: accent }"></div>

        <main class="mx-auto max-w-2xl px-4 pb-16 pt-8 sm:px-6 sm:pt-12">
            <!-- Business -->
            <header class="mb-8 flex items-center justify-between gap-4">
                <img v-if="business.logo" :src="business.logo" :alt="business.name" class="max-h-14 max-w-[220px] object-contain">
                <div v-else class="text-lg font-bold text-gray-900">{{ business.name }}</div>
            </header>

            <div v-if="onsite && open" class="mb-6 flex items-start gap-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                <DevicePhoneMobileIcon class="mt-0.5 h-5 w-5 shrink-0" />
                <span><strong>Vor-Ort-Modus:</strong> Die Unterschrift wird auf diesem Gerät von {{ business.name }} geleistet und so im Protokoll vermerkt.</span>
            </div>

            <!-- Done -->
            <section v-if="state === 'done'" class="rounded-3xl bg-white p-6 shadow-[0_20px_50px_-25px_rgba(0,0,0,0.25)] ring-1 ring-gray-200 sm:p-8">
                <template v-if="done.decision === 'declined'">
                    <XCircleIcon class="h-12 w-12 text-gray-400" />
                    <h1 class="mt-4 text-2xl font-bold text-gray-900">Danke für Ihre Rückmeldung</h1>
                    <p class="mt-2 text-gray-600">Sie haben das Angebot {{ offer.number }} abgelehnt. {{ business.name }} wurde informiert.</p>
                </template>
                <template v-else>
                    <div class="flex h-14 w-14 items-center justify-center rounded-full" :style="{ background: accent + '1a' }">
                        <CheckCircleIcon class="h-9 w-9" :style="{ color: accent }" />
                    </div>
                    <h1 class="mt-4 text-2xl font-bold text-gray-900">{{ done.decision === 'confirmed' ? 'Vielen Dank für Ihre Bestätigung!' : 'Vielen Dank für Ihren Auftrag!' }}</h1>
                    <p class="mt-2 text-gray-600">
                        {{ done.decision === 'confirmed' ? 'Das Angebot' : 'Sie haben das Angebot' }} <strong>{{ offer.number }}</strong> „{{ offer.title }}“
                        {{ done.decision === 'confirmed' ? 'wurde' : '' }} am {{ decidedAt }} Uhr von <strong>{{ done.signer_name }}</strong> digital unterschrieben.
                    </p>
                    <p v-if="done.email" class="mt-3 flex items-center gap-2 text-sm text-gray-500">
                        <EnvelopeIcon class="h-4 w-4" />Eine Bestätigung mit allen Unterlagen geht an {{ done.email }}.
                    </p>
                    <a v-if="links.signed" :href="links.signed" target="_blank" rel="noopener"
                        class="mt-6 inline-flex items-center gap-2 rounded-xl px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:brightness-95"
                        :style="{ background: accent }">
                        <ArrowDownTrayIcon class="h-5 w-5" />Unterschriebenes Angebot (PDF)
                    </a>
                </template>
            </section>

            <!-- No longer possible -->
            <section v-else-if="!open" class="rounded-3xl bg-white p-6 shadow-[0_20px_50px_-25px_rgba(0,0,0,0.25)] ring-1 ring-gray-200 sm:p-8">
                <component :is="state === 'expired' ? ClockIcon : ExclamationTriangleIcon" class="h-12 w-12 text-amber-500" />
                <h1 class="mt-4 text-2xl font-bold text-gray-900">
                    {{ state === 'expired' ? 'Dieses Angebot ist abgelaufen' : state === 'declined' ? 'Dieses Angebot wurde abgelehnt' : 'Dieses Angebot ist nicht mehr gültig' }}
                </h1>
                <p class="mt-2 text-gray-600">
                    <template v-if="state === 'expired'">Das Angebot {{ offer.number }} war bis {{ formatDate(expires) }} gültig.</template>
                    <template v-else-if="state === 'declined'">Das Angebot {{ offer.number }} kann nicht mehr angenommen werden.</template>
                    <template v-else-if="state === 'locked'">Der Link zum Angebot {{ offer.number }} ist derzeit nicht freigegeben.</template>
                    <template v-else>Das Angebot {{ offer.number }} wurde zurückgezogen oder durch eine neuere Fassung ersetzt.</template>
                    Bitte wenden Sie sich an {{ business.name }} – gerne erhalten Sie ein aktuelles Angebot.
                </p>
            </section>

            <!-- Sign / confirm -->
            <template v-else>
                <section class="rounded-3xl bg-white p-6 shadow-[0_20px_50px_-25px_rgba(0,0,0,0.25)] ring-1 ring-gray-200 sm:p-8">
                    <p class="text-xs font-semibold uppercase tracking-wider" :style="{ color: accent }">{{ confirm ? 'Digital bestätigen' : 'Angebot' }} · {{ offer.number }}</p>
                    <h1 class="mt-1 text-2xl font-bold text-gray-900 sm:text-3xl">{{ offer.title }}</h1>
                    <p class="mt-1 text-gray-500">{{ offer.type_label }} für {{ offer.customer }} · vom {{ formatDate(offer.offer_date) }}</p>

                    <div v-if="confirm" class="mt-5 rounded-2xl bg-gray-50 px-4 py-3 text-sm text-gray-700 ring-1 ring-gray-200">
                        Sie haben dieses Angebot am <strong>{{ formatDate(offer.accepted_at) }}</strong> bereits auf Papier angenommen – vielen Dank!
                        Bitte unterschreiben Sie es hier noch einmal digital, damit Sie und {{ business.name }} alle Unterlagen auch digital haben.
                    </div>

                    <!-- Amounts -->
                    <dl class="mt-6 divide-y divide-gray-100 text-sm">
                        <div class="flex justify-between gap-4 py-2.5">
                            <dt class="text-gray-600">{{ offer.type_label }}-Erstellung <span class="text-gray-400">(einmalig)</span></dt>
                            <dd class="font-medium tabular-nums text-gray-900">{{ formatMoney(offer.project_subtotal) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2.5">
                            <dt class="text-gray-600">Wartung, 12 Monate <span class="text-gray-400">({{ formatMoney(offer.maintenance_monthly_price) }} / Monat)</span></dt>
                            <dd class="font-medium tabular-nums text-gray-900">{{ formatMoney(offer.maintenance_annual_price) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2.5">
                            <dt class="text-gray-600">Summe netto</dt>
                            <dd class="tabular-nums text-gray-900">{{ formatMoney(offer.subtotal) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2.5">
                            <dt class="text-gray-600">USt. {{ String(offer.tax_rate).replace('.', ',') }} %</dt>
                            <dd class="tabular-nums text-gray-900">{{ formatMoney(offer.tax_amount) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 pt-3 text-base">
                            <dt class="font-semibold text-gray-900">Gesamt brutto</dt>
                            <dd class="font-bold tabular-nums text-gray-900">{{ formatMoney(offer.total) }}</dd>
                        </div>
                    </dl>
                    <p v-if="offer.contract_terms" class="mt-3 text-xs leading-relaxed text-gray-500">
                        Die Wartung läuft mindestens 12 Monate und verlängert sich danach wie im Angebot beschrieben. Alle Details stehen im Angebot (PDF).
                    </p>
                </section>

                <!-- Documents -->
                <section class="mt-6">
                    <h2 class="mb-3 text-sm font-semibold text-gray-900">Unterlagen zum Lesen</h2>
                    <div class="grid gap-2">
                        <a v-for="document in documents" :key="document.href" :href="document.href" target="_blank" rel="noopener"
                            class="flex items-center gap-3 rounded-2xl bg-white px-4 py-3 ring-1 ring-gray-200 transition hover:ring-gray-300">
                            <component :is="document.icon" class="h-6 w-6 shrink-0" :style="{ color: accent }" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-gray-900">{{ document.label }}</span>
                                <span class="block text-xs text-gray-500">{{ document.hint }}</span>
                            </span>
                            <ArrowDownTrayIcon class="h-4 w-4 text-gray-400" />
                        </a>
                    </div>
                    <p v-if="dpa.existing" class="mt-3 text-xs text-gray-500">
                        Es gilt der bereits unterschriebene Auftragsverarbeitungsvertrag vom {{ formatDate(dpa.existing) }}.
                    </p>
                </section>

                <!-- Signing -->
                <form class="mt-6 rounded-3xl bg-white p-6 shadow-[0_20px_50px_-25px_rgba(0,0,0,0.25)] ring-1 ring-gray-200 sm:p-8" @submit.prevent="submit">
                    <h2 class="text-lg font-bold text-gray-900">{{ confirm ? 'Digital unterschreiben' : 'Angebot annehmen' }}</h2>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <label class="block">
                            <span class="text-sm font-medium text-gray-700">Ihr Name *</span>
                            <input v-model="form.signer_name" type="text" autocomplete="name" maxlength="120"
                                class="mt-1 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-[var(--accent)] focus:ring-[var(--accent)]"
                                :class="form.errors.signer_name && 'border-red-400'">
                            <span v-if="form.errors.signer_name" class="mt-1 block text-sm text-red-600">{{ form.errors.signer_name }}</span>
                        </label>
                        <label class="block">
                            <span class="text-sm font-medium text-gray-700">Funktion <span class="font-normal text-gray-400">(optional)</span></span>
                            <input v-model="form.signer_role" type="text" autocomplete="organization-title" maxlength="120" placeholder="z. B. Geschäftsführerin"
                                class="mt-1 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-[var(--accent)] focus:ring-[var(--accent)]">
                        </label>
                    </div>

                    <div class="mt-5">
                        <span class="text-sm font-medium text-gray-700">Unterschrift *</span>
                        <VSignaturePad v-model="form.signature" :error="form.errors.signature" class="mt-1" />
                    </div>

                    <label class="mt-5 flex cursor-pointer items-start gap-3 rounded-2xl bg-gray-50 p-4 ring-1 ring-gray-200" :class="form.errors.consent && 'ring-2 ring-red-400'">
                        <input v-model="form.consent" type="checkbox" class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-[var(--accent)] focus:ring-[var(--accent)]">
                        <span class="text-sm leading-relaxed text-gray-700">{{ consent }}</span>
                    </label>
                    <p v-if="form.errors.consent" class="mt-1.5 text-sm text-red-600">{{ form.errors.consent }}</p>
                    <p v-if="form.errors.decision" class="mt-3 text-sm text-red-600">{{ form.errors.decision }}</p>

                    <button type="submit" :disabled="form.processing"
                        class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl px-5 py-3.5 text-base font-semibold text-white shadow-sm transition hover:brightness-95 disabled:opacity-60"
                        :style="{ background: accent }">
                        <CheckCircleIcon class="h-5 w-5" />
                        {{ form.processing ? 'Wird gespeichert …' : confirm ? 'Digital bestätigen' : 'Verbindlich annehmen' }}
                    </button>

                    <p class="mt-3 text-center text-xs text-gray-500">
                        <template v-if="expires">Gültig bis {{ formatDate(expires) }}. </template>Nach dem Unterschreiben erhalten Sie alle Unterlagen als PDF per E-Mail.
                    </p>

                    <!-- Decline -->
                    <div v-if="!confirm" class="mt-6 border-t border-gray-100 pt-5">
                        <button v-if="!declining" type="button" class="text-sm text-gray-500 underline underline-offset-2 hover:text-gray-700" @click="declining = true">
                            Angebot ablehnen
                        </button>
                        <div v-else>
                            <label class="block">
                                <span class="text-sm font-medium text-gray-700">Möchten Sie uns den Grund verraten? <span class="font-normal text-gray-400">(optional)</span></span>
                                <textarea v-model="form.reason" rows="3" maxlength="2000"
                                    class="mt-1 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-[var(--accent)] focus:ring-[var(--accent)]"></textarea>
                            </label>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button type="button" :disabled="form.processing" class="rounded-xl bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700 disabled:opacity-60" @click="decline">
                                    Ja, Angebot ablehnen
                                </button>
                                <button type="button" class="rounded-xl px-4 py-2.5 text-sm font-medium text-gray-600 ring-1 ring-gray-200 hover:bg-gray-50" @click="declining = false">
                                    Abbrechen
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </template>

            <!-- Contact -->
            <footer class="mt-10 text-center text-sm text-gray-500">
                <div class="font-semibold text-gray-700">{{ business.name }}</div>
                <div v-if="business.person && business.person !== business.name">{{ business.person }}</div>
                <div class="mt-2 flex flex-wrap items-center justify-center gap-x-4 gap-y-1">
                    <a v-if="business.email" :href="`mailto:${business.email}`" class="inline-flex items-center gap-1 hover:text-gray-800"><EnvelopeIcon class="h-4 w-4" />{{ business.email }}</a>
                    <a v-if="business.phone" :href="`tel:${business.phone.replace(/\s+/g, '')}`" class="inline-flex items-center gap-1 hover:text-gray-800"><PhoneIcon class="h-4 w-4" />{{ business.phone }}</a>
                    <a v-if="business.website" :href="business.website.startsWith('http') ? business.website : `https://${business.website}`" target="_blank" rel="noopener" class="inline-flex items-center gap-1 hover:text-gray-800"><GlobeAltIcon class="h-4 w-4" />{{ business.website.replace(/^https?:\/\//, '') }}</a>
                </div>
            </footer>
        </main>
    </div>
</template>
