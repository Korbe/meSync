<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import SignaturePad from 'signature_pad';
import { ArrowPathIcon } from '@heroicons/vue/24/outline';

/*
 * Field to sign with finger, pen or mouse. Emits the signature as PNG data URI (transparent
 * background), or null when cleared.
 */

defineProps({
    modelValue: { type: String, default: null },
    error: { type: String, default: null },
});

const emit = defineEmits(['update:modelValue']);

const canvas = ref(null);
const empty = ref(true);
let pad = null;
let width = 0;

// Sharp lines on retina screens: canvas in device pixels, keep what was drawn
const resize = () => {
    const element = canvas.value;
    if (!element || element.offsetWidth === width) return;

    width = element.offsetWidth;
    const ratio = Math.max(window.devicePixelRatio || 1, 1);
    const data = pad?.toData() ?? [];

    element.width = element.offsetWidth * ratio;
    element.height = element.offsetHeight * ratio;
    element.getContext('2d').scale(ratio, ratio);
    pad?.clear();

    if (data.length) pad.fromData(data);
};

const clear = () => {
    pad.clear();
    empty.value = true;
    emit('update:modelValue', null);
};

onMounted(() => {
    pad = new SignaturePad(canvas.value, {
        penColor: '#0a2540',
        minWidth: 0.8,
        maxWidth: 2.6,
        backgroundColor: 'rgba(0,0,0,0)',
    });

    pad.addEventListener('endStroke', () => {
        empty.value = pad.isEmpty();
        emit('update:modelValue', pad.isEmpty() ? null : pad.toDataURL('image/png'));
    });

    resize();
    window.addEventListener('resize', resize);
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', resize);
    pad?.off();
});
</script>

<template>
    <div>
        <div class="relative overflow-hidden rounded-xl bg-white ring-1 transition"
            :class="error ? 'ring-2 ring-red-400' : 'ring-gray-300 focus-within:ring-2 focus-within:ring-[#1fadae]'">
            <canvas ref="canvas" class="block h-48 w-full touch-none select-none sm:h-56" aria-label="Unterschriftsfeld"></canvas>

            <!-- Signing line -->
            <div class="pointer-events-none absolute inset-x-6 bottom-10 border-b border-dashed border-gray-300"></div>
            <div class="pointer-events-none absolute bottom-3 left-6 text-xs text-gray-400">
                {{ empty ? 'Hier mit Finger, Stift oder Maus unterschreiben' : 'Unterschrift' }}
            </div>

            <button v-if="!empty" type="button" class="absolute right-2 top-2 inline-flex items-center gap-1 rounded-lg bg-white/90 px-2.5 py-1.5 text-xs font-medium text-gray-600 ring-1 ring-gray-200 hover:text-gray-900"
                @click="clear">
                <ArrowPathIcon class="h-3.5 w-3.5" />Neu
            </button>
        </div>
        <p v-if="error" class="mt-1.5 text-sm text-red-600">{{ error }}</p>
    </div>
</template>
