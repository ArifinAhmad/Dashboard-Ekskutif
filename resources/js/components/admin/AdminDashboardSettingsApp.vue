<script setup>
import { reactive } from 'vue';
import { ArrowPathIcon, ArrowsUpDownIcon, ChartBarIcon } from '@heroicons/vue/24/outline';

const props = defineProps({
    csrf: String,
    settings: Object,
    targets: Object,
    updateUrl: String,
    errors: Array,
});

const form = reactive({
    refresh_minutes: Math.floor(props.settings.refresh_seconds / 60),
    scroll_speed: props.settings.scroll_speed,
    target_month: props.targets.month,
    ralan_target: props.targets.ralan_target,
    ranap_target: props.targets.ranap_target,
    igd_target: props.targets.igd_target,
});

const fields = [
    ['refresh_minutes', 'Interval Auto-refresh', 'menit', ArrowPathIcon],
    ['scroll_speed', 'Kecepatan Auto-scroll', 'px/detik', ArrowsUpDownIcon],
    ['ralan_target', 'Target Rawat Jalan', 'kunjungan', ChartBarIcon],
    ['ranap_target', 'Target Rawat Inap', 'kunjungan', ChartBarIcon],
    ['igd_target', 'Target IGD', 'kunjungan', ChartBarIcon],
];
</script>

<template>
    <div class="space-y-6">
        <section class="rounded-3xl bg-gradient-to-r from-emerald-700 to-teal-500 p-7 text-white shadow-xl">
            <span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-black uppercase tracking-[.16em]">Administrasi</span>
            <h1 class="mt-3 text-3xl font-bold">Pengaturan Dashboard</h1>
            <p class="mt-2 text-sm text-white/80">Atur pembaruan, auto-scroll, dan target pelayanan global.</p>
        </section>

        <div v-if="errors?.length" class="rounded-xl bg-rose-50 p-4 text-sm text-rose-700">
            {{ errors.join(' · ') }}
        </div>

        <form :action="updateUrl" method="POST" class="rounded-2xl bg-white p-6 shadow-sm">
            <input type="hidden" name="_token" :value="csrf">
            <input type="hidden" name="_method" value="PUT">

            <label class="mb-5 grid max-w-xs gap-1 text-xs font-semibold text-slate-600">
                Bulan Target
                <input v-model="form.target_month" type="month" name="target_month" required class="rounded-xl border border-slate-200 p-3 text-slate-800">
            </label>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <label v-for="field in fields" :key="field[0]" class="rounded-2xl bg-slate-50/80 p-5">
                    <component :is="field[3]" class="h-6 w-6 text-teal-600" />
                    <strong class="mt-3 block text-sm text-slate-800">{{ field[1] }}</strong>
                    <div class="mt-4 flex items-center gap-2">
                        <input
                            v-model.number="form[field[0]]"
                            :name="field[0]"
                            type="number"
                            min="0"
                            required
                            class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white p-3 text-right font-bold text-slate-900"
                        >
                        <span class="text-[10px] font-semibold text-slate-400">{{ field[2] }}</span>
                    </div>
                </label>
            </div>

            <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-teal-50 p-4">
                <span class="text-xs font-semibold text-teal-700">Refresh {{ form.refresh_minutes }} menit · Scroll {{ form.scroll_speed }} px/detik</span>
                <button class="rounded-xl bg-teal-600 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-teal-700">
                    Simpan Pengaturan
                </button>
            </div>
        </form>
    </div>
</template>
