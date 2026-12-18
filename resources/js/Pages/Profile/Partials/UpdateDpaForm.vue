<script setup>
import { useForm } from '@inertiajs/vue3';
import { ShieldCheckIcon, EyeIcon } from '@heroicons/vue/24/outline';
import VButton from '@/components/VButton.vue';
import VActionMessage from '@/components/VActionMessage.vue';

/*
 * Data processing agreement (AVV): signed digitally along with the first offer of a customer.
 * Markdown text with placeholders; parties, date and signatures are added automatically.
 */

const props = defineProps({
    dpa: { type: Object, default: null },   // enabled, template, custom
});

const form = useForm({
    dpa_enabled: props.dpa?.enabled ?? true,
    dpa_template: props.dpa?.template ?? '',
});

const placeholders = [
    ['{angebot}', 'z. B. „Angebot A-2026-014 vom 18.12.2026“'],
    ['{auftraggeber}', 'Firmenname des Kunden'],
    ['{auftragnehmer}', 'deine Unternehmensbezeichnung'],
];

const submit = () => form.put(route('business-profile.dpa.update'), { preserveScroll: true });
</script>

<template>
    <section class="card overflow-hidden">
        <form @submit.prevent="submit">
            <div class="p-6">
                <h2 class="card-title"><ShieldCheckIcon class="h-5 w-5 text-primary-500" />Auftragsverarbeitungsvertrag (AVV)</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Unterschreibt der Kunde mit seinem ersten digital angenommenen Angebot automatisch mit. Vertragsparteien, Datum und
                    beide Unterschriften setzt meSync selbst ein – hier steht nur der Vertragstext.
                </p>

                <label class="mt-5 flex cursor-pointer items-center gap-3 text-sm font-medium text-gray-800 dark:text-gray-200">
                    <input v-model="form.dpa_enabled" type="checkbox" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500 dark:border-white/20 dark:bg-white/5">
                    AVV beim digitalen Unterschreiben mitunterschreiben lassen
                </label>

                <div class="mt-5">
                    <label for="dpa_template" class="mb-1 block text-sm font-medium">Vertragstext <span class="font-normal text-gray-500">(Markdown: „## Überschrift“, „**fett**“, „- Aufzählung“)</span></label>
                    <textarea id="dpa_template" v-model="form.dpa_template" rows="16" class="form-textarea w-full font-mono text-xs leading-relaxed" :disabled="!form.dpa_enabled"></textarea>
                    <div v-if="form.errors.dpa_template" class="mt-1 text-xs text-red-500">{{ form.errors.dpa_template }}</div>
                    <p class="mt-1 text-xs text-gray-500">Feld leeren = Standardtext. Gilt für künftige Unterschriften, bereits unterschriebene AVVs bleiben, wie sie sind.</p>
                </div>

                <div class="mt-4 flex flex-wrap gap-x-6 gap-y-1 text-xs text-gray-500">
                    <span v-for="[key, hint] in placeholders" :key="key"><code class="rounded bg-gray-100 px-1 py-0.5 text-gray-800 dark:bg-white/10 dark:text-gray-200">{{ key }}</code> {{ hint }}</span>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-gray-200 bg-gray-50/80 px-6 py-4 dark:border-white/[0.06] dark:bg-white/[0.02]">
                <VActionMessage :on="form.recentlySuccessful" class="mr-3">Gespeichert.</VActionMessage>
                <a :href="route('business-profile.dpa.preview')" target="_blank" rel="noopener" class="btn border-gray-200 bg-white text-gray-700 hover:border-gray-300 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
                    <EyeIcon class="mr-2 h-5 w-5" />Vorschau (gespeicherter Text)
                </a>
                <VButton type="submit" :disabled="form.processing">Speichern</VButton>
            </div>
        </form>
    </section>
</template>
