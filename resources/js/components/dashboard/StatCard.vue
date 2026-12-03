<script setup>
import { ArrowDownRightIcon, ArrowRightIcon, ArrowUpRightIcon } from '@heroicons/vue/24/solid';
import Sparkline from './Sparkline.vue';

defineProps({ title: String, value: [String, Number], change: Number, values: Array, tone: Object, icon: Object, loading: Boolean, href: String });
</script>

<template>
    <component :is="href ? 'a' : 'article'" :href="href || undefined" class="group block rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-teal-200 hover:shadow-lg" :class="href ? 'cursor-pointer focus:outline-none focus:ring-4 focus:ring-teal-100' : ''">
        <div v-if="loading" class="space-y-4"><div class="h-11 w-11 animate-pulse rounded-xl bg-slate-100"></div><div class="h-4 w-2/3 animate-pulse rounded bg-slate-100"></div><div class="h-8 w-1/2 animate-pulse rounded bg-slate-100"></div></div>
        <template v-else>
            <div class="flex items-start justify-between"><span class="grid h-11 w-11 place-items-center rounded-xl text-white shadow-md" :style="{ background: tone.color }"><component :is="icon" class="h-5 w-5" /></span><span class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-[10px] font-bold" :class="change >= 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'"><ArrowUpRightIcon v-if="change >= 0" class="h-3 w-3" /><ArrowDownRightIcon v-else class="h-3 w-3" />{{ Math.abs(change).toLocaleString('id-ID') }}%</span></div>
            <p class="mt-4 text-[10px] font-bold uppercase tracking-wide text-slate-400">{{ title }}</p><strong class="mt-1 block text-3xl tracking-tight text-slate-900">{{ Number(value).toLocaleString('id-ID') }}</strong><Sparkline :values="values" :color="tone.color" /><span v-if="href" class="mt-1 inline-flex items-center gap-1 text-[10px] font-bold text-teal-700 opacity-80 transition group-hover:gap-2 group-hover:opacity-100">Lihat dashboard detail<ArrowRightIcon class="h-3 w-3" /></span>
        </template>
    </component>
</template>
