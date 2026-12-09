<script setup>
import { ArrowPathIcon } from '@heroicons/vue/24/outline';

defineProps({
    visible: { type: Boolean, default: false },
    title: { type: String, default: 'Memuat data...' },
    message: { type: String, default: 'Sedang mengambil dan menyiapkan data untuk periode yang dipilih.' },
    tone: { type: String, default: 'teal' },
    floating: { type: Boolean, default: true },
});

const toneClasses = {
    teal: {
        inline: 'border-teal-200 bg-teal-50/90 text-teal-900',
        icon: 'bg-teal-600 text-white',
        sub: 'text-teal-700',
        toast: 'border-teal-200 bg-white/95 text-slate-900 shadow-lg ring-1 ring-teal-500/20',
    },
    sky: {
        inline: 'border-sky-200 bg-sky-50/90 text-sky-900',
        icon: 'bg-sky-600 text-white',
        sub: 'text-sky-700',
        toast: 'border-sky-200 bg-white/95 text-slate-900 shadow-lg ring-1 ring-sky-500/20',
    },
    purple: {
        inline: 'border-purple-200 bg-purple-50/90 text-purple-900',
        icon: 'bg-purple-600 text-white',
        sub: 'text-purple-700',
        toast: 'border-purple-200 bg-white/95 text-slate-900 shadow-lg ring-1 ring-purple-500/20',
    },
};
</script>

<template>
    <div
        v-if="visible"
        role="status"
        aria-live="polite"
        class="flex items-center gap-3 rounded-2xl border px-4 py-3 text-xs shadow-xs transition-all"
        :class="(toneClasses[tone] || toneClasses.teal).inline"
    >
        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-xl" :class="(toneClasses[tone] || toneClasses.teal).icon">
            <ArrowPathIcon class="h-4 w-4 animate-spin" />
        </span>
        <div class="min-w-0 flex-1">
            <strong class="block text-xs font-bold">{{ title }}</strong>
            <p class="mt-0.5 truncate text-[11px]" :class="(toneClasses[tone] || toneClasses.teal).sub">{{ message }}</p>
        </div>
        <span class="hidden shrink-0 rounded-full bg-white/80 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider sm:inline-block" :class="(toneClasses[tone] || toneClasses.teal).sub">
            Loading
        </span>
    </div>

    <Teleport v-if="floating && visible" to="body">
        <div
            role="alert"
            aria-live="assertive"
            class="fixed right-5 top-5 z-[120] flex max-w-sm items-center gap-3 rounded-2xl border px-4 py-3 backdrop-blur-md"
            :class="(toneClasses[tone] || toneClasses.teal).toast"
        >
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl" :class="(toneClasses[tone] || toneClasses.teal).icon">
                <ArrowPathIcon class="h-4 w-4 animate-spin" />
            </span>
            <div class="min-w-0">
                <strong class="block text-xs font-bold">{{ title }}</strong>
                <p class="mt-0.5 text-[11px] text-slate-500">{{ message }}</p>
            </div>
        </div>
    </Teleport>
</template>
