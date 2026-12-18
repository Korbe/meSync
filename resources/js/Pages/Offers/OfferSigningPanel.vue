<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import {
    PencilSquareIcon, LinkIcon, ClipboardDocumentIcon, ClipboardDocumentCheckIcon, DevicePhoneMobileIcon,     ArrowDownTrayIcon, EyeIcon, ShieldCheckIcon, CheckBadgeIcon, XCircleIcon, ArrowUpTrayIcon, TrashIcon, DocumentIcon,
    EnvelopeIcon, QrCodeIcon, LockClosedIcon, LockOpenIcon,
} from '@heroicons/vue/24/outline';
import VButton from '@/components/VButton.vue';
import SendInvoiceModal from '@/Pages/Invoices/SendInvoiceModal.vue';
import { confirm } from '@/composables/useConfirm';
import { formatDate, formatDateTime } from '@/utils/format';
import { copyToClipboard } from '@/utils/clipboard';

/*
 * Digital signature of an offer: link + QR code for the customer, confirmation of offers
 * accepted on paper, the result with the signed PDF, data processing agreement, paper scan.
 */

const props = defineProps({
    offer: Object,
    signing: Object,
    confirmMail: Object,
    mail: Object,   // offer mail (open offers): link to sign + offer, terms and privacy policy
});

const copied = ref(false);
const linkText = ref(null);
const showQr = ref(false);
const sending = ref(false);
const uploading = ref(false);

const link = () => props.signing.link;
const open = () => !props.offer.accepted_at && !props.offer.declined_at && !props.offer.withdrawn_at;
const signed = () => ['accepted', 'confirmed'].includes(props.signing.result?.decision);

const copy = async () => {
    if (!(await copyToClipboard(link().url))) {
        // Copying blocked: select the link so it can be copied by hand
        window.getSelection()?.selectAllChildren(linkText.value);
        return;
    }

    copied.value = true;
    setTimeout(() => copied.value = false, 2000);
};

const createLink = () => router.post(route('offers.signature.store', props.offer.id), {}, { preserveScroll: true });

const requestConfirmation = async () => {
    if (await confirm({
        title: 'Digital bestätigen lassen?',
        message: 'Der Kunde unterschreibt das schon auf Papier angenommene Angebot noch einmal digital und bekommt danach alles als PDF. Der Link ist 30 Tage gültig. Das Angebot, die Rechnung und der Wartungsvertrag bleiben unverändert.',
        confirmText: 'Link erstellen',
    })) createLink();
};

const lock = async () => {
    if (await confirm({
        title: 'Link sperren?',
        message: 'Link und QR-Code funktionieren nicht mehr, bis du den Link wieder freigibst – auch auf dem Ausdruck beim Kunden. Das Angebot selbst bleibt offen.',
        confirmText: 'Sperren',
    })) router.post(route('offers.signature.lock', props.offer.id), {}, { preserveScroll: true });
};

const unlock = () => router.delete(route('offers.signature.unlock', props.offer.id), { preserveScroll: true });

const toggleDpa = (renew) => router.patch(route('offers.renew-dpa', props.offer.id), { renew }, { preserveScroll: true });

const uploadPaper = (file) => {
    if (!file) return;
    uploading.value = true;
    router.post(route('offers.paper.store', props.offer.id), { file }, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => uploading.value = false,
    });
};

const removePaper = async () => {
    if (await confirm({ title: 'Scan entfernen?', message: 'Der Scan des unterschriebenen Angebots wird gelöscht.', confirmText: 'Entfernen', variant: 'danger' })) {
        router.delete(route('offers.paper.destroy', props.offer.id), { preserveScroll: true });
    }
};
</script>

<template>
    <section class="card mb-6 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="card-title"><PencilSquareIcon class="h-5 w-5 text-primary-500" />Digitale Unterschrift</h2>
            <span v-if="link()?.first_viewed_at" class="inline-flex items-center gap-1.5 rounded-full bg-accent/10 px-2.5 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-accent/40 dark:text-accent">
                <EyeIcon class="h-3.5 w-3.5" />Vom Kunden angesehen am {{ formatDateTime(link().first_viewed_at) }}<template v-if="link().last_viewed_at !== link().first_viewed_at"> · zuletzt {{ formatDateTime(link().last_viewed_at) }}</template>
            </span>
            <span v-else-if="link() && ['sign', 'confirm'].includes(link().state)" class="text-xs text-gray-500">Noch nicht vom Kunden geöffnet</span>
        </div>

        <!-- Result -->
        <div v-if="signing.result" class="mt-4 rounded-xl px-4 py-3 ring-1"
            :class="signed() ? 'bg-primary-500/[0.06] ring-primary-500/25' : 'bg-red-500/[0.05] ring-red-500/20'">
            <div class="flex flex-wrap items-start gap-3">
                <CheckBadgeIcon v-if="signed()" class="h-6 w-6 shrink-0 text-primary-500" />
                <XCircleIcon v-else class="h-6 w-6 shrink-0 text-red-500" />
                <div class="min-w-0 flex-1 text-sm text-gray-700 dark:text-gray-300">
                    <div class="font-semibold text-gray-900 dark:text-white">{{ signing.result.label }} am {{ formatDateTime(signing.result.decided_at) }}</div>
                    <div v-if="signing.result.signer_name">
                        von <strong>{{ signing.result.signer_name }}</strong><template v-if="signing.result.signer_role">, {{ signing.result.signer_role }}</template> · {{ signing.result.method }}
                    </div>
                    <div v-if="signing.result.reason" class="mt-1">Grund: „{{ signing.result.reason }}“</div>
                    <div v-if="signing.result.includes_dpa" class="mt-1 inline-flex items-center gap-1 text-xs text-gray-500"><ShieldCheckIcon class="h-4 w-4" />Auftragsverarbeitungsvertrag mitunterschrieben</div>
                    <div v-if="signing.result.document_hash" class="mt-1 truncate font-mono text-[11px] text-gray-400" :title="signing.result.document_hash">SHA-256 {{ signing.result.document_hash }}</div>
                </div>
                <a v-if="signing.result.download" :href="signing.result.download" target="_blank" rel="noopener" class="btn shrink-0 bg-primary-500 text-white hover:bg-primary-600">
                    <ArrowDownTrayIcon class="mr-2 h-5 w-5" />Unterschriebenes PDF
                </a>
            </div>
        </div>

        <!-- Ways to sign: mail, on site, QR code on the printed offer -->
        <div v-if="link() && ['sign', 'confirm'].includes(link().state)" class="mt-4">
            <p class="text-sm text-gray-600 dark:text-gray-400">
                <template v-if="link().state === 'confirm'">Auf Papier angenommen – der Kunde bestätigt das Angebot digital und bekommt danach alles als PDF.</template>
                <template v-else>So nimmt der Kunde das Angebot digital an – per E-Mail, bei dir vor Ort oder über den QR-Code auf dem Ausdruck.</template>
                Gültig bis <strong>{{ formatDate(link().expires) }}</strong>.
            </p>
            <div class="mt-3 flex flex-wrap gap-2">
                <VButton @click="sending = true">
                    <span class="inline-flex items-center"><EnvelopeIcon class="mr-2 h-5 w-5" />{{ link().state === 'confirm' ? 'Bestätigung anfordern' : 'Zum Unterschreiben senden' }}</span>
                </VButton>
                <a :href="`${link().url}?vor-ort=1`" target="_blank" rel="noopener" class="btn border-gray-200 bg-white text-gray-700 hover:border-gray-300 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
                    <DevicePhoneMobileIcon class="mr-2 h-5 w-5" />Vor Ort unterschreiben
                </a>
                <VButton variant="secondary" @click="showQr = !showQr">
                    <span class="inline-flex items-center"><QrCodeIcon class="mr-2 h-5 w-5" />QR-Code</span>
                </VButton>
            </div>
            <div v-if="showQr" class="mt-4 flex items-center gap-4">
                <img :src="link().qr" alt="QR-Code zum Unterschreiben" class="h-44 w-44 rounded-xl bg-white p-2 ring-1 ring-gray-200">
                <p class="text-sm text-gray-500">Steht auch auf dem Angebots-PDF. Der Kunde scannt ihn mit dem Handy und unterschreibt dort.</p>
            </div>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="flex min-w-0 flex-1 items-center gap-2 rounded-xl bg-gray-50 px-3 py-2 ring-1 ring-gray-200 dark:bg-white/[0.03] dark:ring-white/10">
                    <LinkIcon class="h-4 w-4 shrink-0 text-gray-400" />
                    <span ref="linkText" class="truncate font-mono text-sm text-gray-700 dark:text-gray-300">{{ link().url }}</span>
                    <button type="button" class="ml-auto shrink-0 rounded-lg p-1.5 text-gray-500 hover:bg-primary-500/10 hover:text-primary-600" :title="copied ? 'Kopiert!' : 'Link kopieren'" @click="copy">
                        <ClipboardDocumentCheckIcon v-if="copied" class="h-5 w-5 text-primary-500" />
                        <ClipboardDocumentIcon v-else class="h-5 w-5" />
                    </button>
                </div>
                <button type="button" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm text-gray-500 hover:bg-gray-500/10 hover:text-gray-700 dark:hover:text-gray-300" @click="lock">
                    <LockClosedIcon class="h-4 w-4" />Link sperren
                </button>
            </div>
        </div>

        <!-- Link blocked: the offer stays open -->
        <div v-else-if="link()?.state === 'locked'" class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-amber-500/[0.06] px-4 py-3 ring-1 ring-amber-500/25">
            <p class="text-sm text-gray-700 dark:text-gray-300">
                <LockClosedIcon class="mr-1 inline h-4 w-4 text-amber-500" />Link gesperrt – Link und QR-Code funktionieren nicht. Das Angebot ist weiterhin offen.
            </p>
            <VButton variant="secondary" @click="unlock">
                <span class="inline-flex items-center"><LockOpenIcon class="mr-2 h-5 w-5" />Link wieder freigeben</span>
            </VButton>
        </div>

        <!-- Accepted on paper: ask for the digital confirmation -->
        <div v-else-if="offer.accepted_at && !signed()" class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-600 dark:text-gray-400">
                <template v-if="link()?.state === 'expired'">Der Link zur Bestätigung ist abgelaufen.</template>
                <template v-else>Auf Papier angenommen? Lass es den Kunden noch digital unterschreiben – er bekommt danach alles als PDF.</template>
            </p>
            <VButton @click="requestConfirmation">
                <span class="inline-flex items-center"><PencilSquareIcon class="mr-2 h-5 w-5" />{{ link()?.state === 'expired' ? 'Neuen Link erstellen' : 'Digital bestätigen lassen' }}</span>
            </VButton>
        </div>

        <!-- Open offer without a link yet (e.g. sent before digital signing existed) -->
        <div v-else-if="!link() && open()" class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-600 dark:text-gray-400">Noch kein Link zum digitalen Annehmen.</p>
            <div class="flex flex-wrap gap-2">
                <VButton v-if="mail" @click="sending = true"><span class="inline-flex items-center"><EnvelopeIcon class="mr-2 h-5 w-5" />Zum Unterschreiben senden</span></VButton>
                <VButton variant="secondary" @click="createLink"><span class="inline-flex items-center"><LinkIcon class="mr-2 h-5 w-5" />Link erstellen</span></VButton>
            </div>
        </div>

        <p v-else-if="offer.withdrawn_at" class="mt-4 text-sm text-gray-600 dark:text-gray-400">
            Angebot zurückgezogen am {{ formatDateTime(offer.withdrawn_at) }} – der Kunde kann es nicht mehr annehmen. Über „Wieder öffnen“ oben funktionieren Link und QR-Code wieder.
        </p>

        <!-- Data processing agreement -->
        <div v-if="signing.dpa.enabled && !signed() && (open() || link()?.state === 'confirm' || offer.accepted_at)" class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-gray-100 pt-4 text-sm text-gray-600 dark:border-white/[0.06] dark:text-gray-400">
            <ShieldCheckIcon class="h-5 w-5 text-primary-500" />
            <template v-if="signing.dpa.existing">
                <span>AVV vorhanden: unterschrieben am {{ formatDate(signing.dpa.existing.date) }} (Angebot
                    <Link :href="route('offers.edit', signing.dpa.existing.offer_id)" class="underline">{{ signing.dpa.existing.offer }}</Link>)</span>
                <label class="inline-flex cursor-pointer items-center gap-2">
                    <input type="checkbox" :checked="signing.dpa.renew" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500 dark:border-white/20 dark:bg-white/5" @change="toggleDpa($event.target.checked)">
                    AVV mit diesem Angebot neu unterschreiben lassen
                </label>
            </template>
            <span v-else>Der Auftragsverarbeitungsvertrag wird beim Unterschreiben automatisch mitunterschrieben.</span>
        </div>

        <!-- Scan of the paper signature -->
        <div v-if="offer.accepted_at" class="mt-4 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-4 text-sm dark:border-white/[0.06]">
            <DocumentIcon class="h-5 w-5 text-gray-400" />
            <template v-if="signing.paper">
                <a :href="signing.paper.url" target="_blank" rel="noopener" class="text-gray-700 hover:text-primary-600 dark:text-gray-300">
                    Papier-Unterschrift: <span class="underline">{{ signing.paper.name }}</span>
                </a>
                <span class="text-xs text-gray-400">hochgeladen am {{ formatDate(signing.paper.uploaded_at) }}</span>
                <button type="button" class="rounded-lg p-1.5 text-gray-500 hover:bg-red-500/10 hover:text-red-500" title="Entfernen" @click="removePaper"><TrashIcon class="h-4 w-4" /></button>
            </template>
            <label v-else class="inline-flex cursor-pointer items-center gap-2 text-gray-600 hover:text-primary-600 dark:text-gray-400">
                <input type="file" accept="application/pdf,image/png,image/jpeg,image/webp" class="hidden" @change="uploadPaper($event.target.files[0])">
                <ArrowUpTrayIcon class="h-4 w-4" />{{ uploading ? 'Wird hochgeladen …' : 'Scan des auf Papier unterschriebenen Angebots hochladen' }}
            </label>
        </div>

        <!-- Accepted on paper: ask for the confirmation -->
        <SendInvoiceModal v-if="offer.accepted_at && confirmMail" :show="sending" :document="{ number: offer.number }" label="Angebot" :mail="confirmMail"
            :action="route('offers.signature.send', offer.id)" :title="`Angebot ${offer.number} digital bestätigen lassen`"
            note="Die Mail enthält einen Button zur Bestätigungsseite. Nach dem Unterschreiben bekommt der Kunde alles als PDF."
            @close="sending = false" />
        <!-- Open offer: the offer mail with the link to sign -->
        <SendInvoiceModal v-else-if="mail" :show="sending" :document="offer" label="Angebot" :mail="mail"
            :action="route('offers.send', offer.id)" :title="`Angebot ${offer.number} zum Unterschreiben senden`"
            note="Die Mail enthält einen Button zur Annahme-Seite, dazu Angebot, AGB und Datenschutzerklärung als PDF."
            @close="sending = false" />
    </section>
</template>
