<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { EyeIcon, NoSymbolIcon, CheckCircleIcon, XCircleIcon, ArrowUturnLeftIcon, DocumentDuplicateIcon, LockClosedIcon, HandRaisedIcon, DocumentTextIcon } from '@heroicons/vue/24/outline';
import Layout from '@/Layouts/Layout.vue';
import VButton from '@/components/VButton.vue';
import OfferForm from './OfferForm.vue';
import OfferStatusBadge from './OfferStatusBadge.vue';
import OfferSigningPanel from './OfferSigningPanel.vue';
import ContractStatusBadge from '@/Pages/MaintenanceContracts/StatusBadge.vue';
import { confirm, confirmState } from '@/composables/useConfirm';
import { formatDate, formatDateTime, formatMoney } from '@/utils/format';

const props = defineProps({
    offer: Object,
    mail: Object,
    locked: Boolean,
    canReopen: Boolean,
    signing: Object,
    confirmMail: Object,
    customers: Array,
    catalog: Array,
    types: Array,
    packages: Array,
    features: Array,
    integrations: Array,
    contentDelivery: Array,
    paymentTerms: Array,
    hints: Object,
});

// Accepted, billed on completion: the invoice comes after the implementation
const inImplementation = computed(() => !!props.offer.accepted_at && !props.offer.invoice && props.offer.payment_terms === 'on_completion');

const post = (name) => router.post(route(name, props.offer.id), {}, { preserveScroll: true });

const accept = async () => {
    if (await confirm({
        title: `Angebot ${props.offer.number} angenommen?`,
        message: 'Danach erstellst du die Projektrechnung, und der Wartungsvertrag wird angelegt. Er wartet auf den Go-Live und wird dort gestartet.',
        confirmText: 'Angenommen',
    })) post('offers.accept');
};

const markSent = async () => {
    if (await confirm({ title: 'Als übergeben markieren?', message: 'Zum Beispiel persönlich oder per Post übergeben. Danach lässt sich das Angebot nicht mehr ändern – Änderungen gehen dann über „Kopie erstellen“.', confirmText: 'Markieren' })) post('offers.sent');
};

const decline = async () => {
    if (await confirm({ title: `Angebot ${props.offer.number} abgelehnt?`, message: 'Das Angebot wird als abgelehnt markiert. Du kannst das später zurücksetzen.', confirmText: 'Als abgelehnt markieren', variant: 'danger' })) post('offers.decline');
};

const reopen = async () => {
    if (await confirm(props.offer.withdrawn_at
        ? { title: `Angebot ${props.offer.number} wieder öffnen?`, message: 'Das Angebot ist danach wieder offen, Link und QR-Code funktionieren wieder.', confirmText: 'Wieder öffnen' }
        : { title: 'Entscheidung zurücksetzen?', message: 'Das Angebot ist danach wieder offen.', confirmText: 'Zurücksetzen' })) post('offers.reopen');
};

// The offer as a whole: it can't be accepted any more (only blocking the link: "Link sperren" below)
const withdraw = async () => {
    if (await confirm({
        title: `Angebot ${props.offer.number} zurückziehen?`,
        message: 'Der Kunde kann das Angebot danach nicht mehr annehmen, auch nicht über Link oder QR-Code. Über „Wieder öffnen“ machst du das rückgängig.',
        confirmText: 'Zurückziehen',
        variant: 'danger',
    })) post('offers.withdraw');
};

// A revised version of an offer the customer has: the old link / QR code should stop working
const duplicate = async () => {
    const undecided = props.offer.sent_at && !props.offer.accepted_at && !props.offer.declined_at && !props.offer.withdrawn_at;
    if (!undecided) return router.post(route('offers.duplicate', props.offer.id), {}, { preserveScroll: true });

    if (await confirm({
        title: 'Kopie erstellen?',
        message: 'Die Kopie bekommt eine neue Nummer und lässt sich bearbeiten.',
        checkbox: `Angebot ${props.offer.number} zurückziehen – Link und QR-Code darauf funktionieren dann nicht mehr`,
        checked: true,
        confirmText: 'Kopie erstellen',
    })) router.post(route('offers.duplicate', props.offer.id), { withdraw: confirmState.checked });
};

const remove = async () => {
    const message = props.offer.maintenance_contract
        ? 'Der Wartungsvertrag und eine eventuelle Rechnung bleiben erhalten.'
        : 'Das lässt sich nicht rückgängig machen.';
    if (await confirm({ title: `Angebot ${props.offer.number} löschen?`, message, confirmText: 'Löschen', variant: 'danger' })) {
        router.delete(route('offers.destroy', props.offer.id));
    }
};
</script>

<template>
    <Layout :title="`Angebot ${offer.number}`" :backTo="route('offers.index')">
        <template v-slot:actions>
            <!-- Plain link in a new tab: the browser shows the PDF (with its own download button) -->
            <a :href="route('offers.download', offer.id)" target="_blank" rel="noopener\" class="btn cursor-pointer bg-primary-500 text-white hover:bg-primary-600 hover:shadow-[0_8px_24px_-8px_rgba(31,173,174,0.8)]">
                <EyeIcon class="mr-2 h-5 w-5" />PDF ansehen
            </a>
            <VButton variant="secondary" @click="duplicate">
                <span class="inline-flex items-center"><DocumentDuplicateIcon class="mr-2 h-5 w-5" />Kopie erstellen</span>
            </VButton>
            <VButton variant="secondary" icon="TrashIcon" @click="remove">Löschen</VButton>
        </template>

        <!-- Status + decision -->
        <section class="card mb-6 flex flex-wrap items-center gap-3 p-4">
            <OfferStatusBadge :status="offer.status" :sent-to="offer.sent_to" />
            <span class="text-sm text-gray-600 dark:text-gray-400">
                <template v-if="offer.status === 'accepted'">Angenommen am <strong>{{ formatDate(offer.accepted_at) }}</strong></template>
                <template v-else-if="offer.status === 'declined'">Abgelehnt am <strong>{{ formatDate(offer.declined_at) }}</strong></template>
                <template v-else-if="offer.status === 'withdrawn'">Zurückgezogen am <strong>{{ formatDate(offer.withdrawn_at) }}</strong></template>
                <template v-else-if="offer.status === 'expired'">Abgelaufen am {{ formatDate(offer.valid_until) }} – nimmt der Kunde trotzdem an, kannst du es weiterhin als angenommen markieren.</template>
                <template v-else>{{ formatMoney(offer.total) }} brutto · gültig bis {{ formatDate(offer.valid_until) }}</template>
            </span>

            <div class="ml-auto flex flex-wrap gap-2">
                <template v-if="!offer.accepted_at && !offer.declined_at && !offer.withdrawn_at">
                    <VButton v-if="!offer.sent_at" variant="secondary" @click="markSent">
                        <span class="inline-flex items-center"><HandRaisedIcon class="mr-2 h-5 w-5" />Als übergeben markieren</span>
                    </VButton>
                    <VButton v-if="offer.sent_at" variant="secondary" @click="withdraw">
                        <span class="inline-flex items-center"><NoSymbolIcon class="mr-2 h-5 w-5" />Zurückziehen</span>
                    </VButton>
                    <VButton variant="secondary" @click="decline">
                        <span class="inline-flex items-center"><XCircleIcon class="mr-2 h-5 w-5" />Abgelehnt</span>
                    </VButton>
                    <VButton @click="accept">
                        <span class="inline-flex items-center"><CheckCircleIcon class="mr-2 h-5 w-5" />Angenommen</span>
                    </VButton>
                </template>
                <VButton v-if="offer.accepted_at && !offer.invoice && !inImplementation" :href="route('invoices.create', { offer: offer.id })" icon="DocumentTextIcon">Rechnung erstellen</VButton>
                <VButton v-if="canReopen" variant="secondary" @click="reopen">
                    <span class="inline-flex items-center"><ArrowUturnLeftIcon class="mr-2 h-5 w-5" />{{ offer.withdrawn_at ? 'Wieder öffnen' : 'Zurücksetzen' }}</span>
                </VButton>
            </div>
        </section>

        <OfferSigningPanel :offer="offer" :signing="signing" :confirm-mail="confirmMail" :mail="mail" />

        <!-- Accepted: what came out of it -->
        <div v-if="inImplementation" class="mb-6 rounded-xl bg-primary-500/[0.06] px-4 py-3 text-sm text-gray-700 ring-1 ring-primary-500/25 dark:text-gray-300">
            Verrechnet wird bei Fertigstellung. Sobald die Arbeit fertig ist: <strong>Rechnung erstellen</strong> – Projekt plus die ersten 12 Monate Wartung.
        </div>
        <div v-else-if="offer.accepted_at && !offer.invoice" class="mb-6 rounded-xl bg-primary-500/[0.06] px-4 py-3 text-sm text-gray-700 ring-1 ring-primary-500/25 dark:text-gray-300">
            Nächster Schritt: <strong>Rechnung erstellen</strong> – Projekt plus die ersten 12 Monate Wartung. Der Wartungsvertrag wird dabei angelegt und startet mit dem Go-Live, die nächste Wartungsrechnung kommt ein Jahr danach.
        </div>
        <div v-if="offer.maintenance_contract || offer.invoice" class="mb-6 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl bg-primary-500/[0.06] px-4 py-3 text-sm text-gray-700 ring-1 ring-primary-500/25 dark:text-gray-300">
            <span v-if="offer.maintenance_contract" class="inline-flex flex-wrap items-center gap-1.5">
                Wartungsvertrag
                <Link :href="route('contracts.edit', offer.maintenance_contract.id)" class="font-semibold underline">{{ offer.maintenance_contract.name }}</Link>
                <ContractStatusBadge :status="offer.maintenance_contract.status" />
            </span>
            <span v-if="offer.invoice" class="inline-flex items-center gap-1.5">
                <DocumentTextIcon class="h-4 w-4 text-primary-500" />Verrechnet mit Rechnung
                <Link :href="route('invoices.edit', offer.invoice.id)" class="font-mono font-semibold underline">{{ offer.invoice.number }}</Link>
            </span>
            <span v-if="offer.maintenance_contract?.status === 'pending'" class="text-gray-500">Sobald die Seite live ist: Vertrag starten{{ offer.maintenance_contract.prepaid_invoice_id ? ' – die ersten 12 Monate sind schon verrechnet.' : ', dann geht die Wartungsrechnung raus.' }}</span>
        </div>

        <!-- Sent -->
        <div v-if="offer.sent_at" class="mb-6 flex items-center gap-3 rounded-xl bg-gray-500/[0.06] px-4 py-3 text-sm text-gray-700 ring-1 ring-gray-500/20 dark:text-gray-300">
            <LockClosedIcon class="h-5 w-5 shrink-0 text-gray-400" />
            <span>
                <template v-if="offer.sent_to">Per E-Mail verschickt am <strong>{{ formatDateTime(offer.sent_at) }}</strong> an <strong>{{ offer.sent_to }}</strong>.</template>
                <template v-else>Übergeben am <strong>{{ formatDateTime(offer.sent_at) }}</strong>.</template>
                Es bleibt so, wie der Kunde es bekommen hat – für Änderungen „Kopie erstellen“.
            </span>
        </div>

        <OfferForm :offer="offer" :customers="customers" :catalog="catalog" :types="types" :packages="packages" :features="features"
            :integrations="integrations" :contentDelivery="contentDelivery" :paymentTerms="paymentTerms" :hints="hints"
            :readonly="locked" is-edit />


    </Layout>
</template>
