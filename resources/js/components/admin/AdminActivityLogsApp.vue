<script setup>
import { reactive, ref } from 'vue';
import { EyeIcon, XMarkIcon } from '@heroicons/vue/24/outline';

const props = defineProps({
    filters: Object,
    rows: Array,
    pagination: Object,
    indexUrl: String,
});

const filter = reactive({
    type: props.filters?.type || 'all',
    date: props.filters?.date || '',
    search: props.filters?.search || '',
});

const detail = ref(null);

const apply = () => {
    const params = new URLSearchParams();
    Object.entries(filter).forEach(([key, value]) => {
        if (value && value !== 'all') params.set(key, value);
    });
    window.location.assign(`${props.indexUrl}?${params}`);
};
</script>

<template>
    <div class="space-y-6">
        <section class="rounded-3xl bg-gradient-to-r from-slate-800 to-teal-600 p-7 text-white shadow-xl">
            <span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-black uppercase tracking-[.16em]">Administrasi</span>
            <h1 class="mt-3 text-3xl font-bold">Log Aktivitas & Error</h1>
            <p class="mt-2 text-sm text-white/80">Monitoring audit trail dan error aplikasi yang telah disanitasi.</p>
        </section>

        <section class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm md:grid-cols-[160px_180px_1fr_auto_auto]">
            <select v-model="filter.type" class="rounded-xl border border-slate-200 p-3 text-xs text-slate-700">
                <option value="all">Semua</option>
                <option value="activity">Aktivitas</option>
                <option value="error">Error Sistem</option>
            </select>
            <input v-model="filter.date" type="date" class="rounded-xl border border-slate-200 p-3 text-xs text-slate-700">
            <input v-model="filter.search" type="search" placeholder="Event, modul, atau pengguna" class="rounded-xl border border-slate-200 p-3 text-xs text-slate-700">
            <button class="rounded-xl bg-teal-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-teal-700" @click="apply">Tampilkan</button>
            <a :href="indexUrl" class="inline-flex items-center justify-center rounded-xl bg-slate-100 px-4 py-2 text-center text-xs font-bold text-slate-600 transition hover:bg-slate-200">Reset</a>
        </section>

        <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th v-for="label in ['Waktu','Status','Event','Modul','Pengguna','IP','Action']" :key="label" class="px-4 py-3">{{ label }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id" class="border-t border-slate-100 hover:bg-slate-50/60">
                            <td class="px-4 py-3 text-slate-600">{{ row.time }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2.5 py-1 text-[9px] font-bold" :class="row.successful ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'">
                                    {{ row.successful ? 'Berhasil' : 'Error' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <b class="text-slate-800">{{ row.event }}</b>
                                <small v-if="row.fingerprint" class="block text-rose-500">#{{ row.fingerprint }}</small>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ row.module }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ row.user }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ row.ip }}</td>
                            <td class="px-4 py-3">
                                <button class="rounded-lg bg-slate-100 p-2 text-slate-600 transition hover:bg-slate-200" @click="detail = row">
                                    <EyeIcon class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <nav class="flex items-center justify-between border-t border-slate-100 p-4 text-xs text-slate-500">
                <span>{{ pagination.total }} log</span>
                <div class="flex items-center gap-2">
                    <a v-if="pagination.prev" :href="pagination.prev" class="rounded-lg bg-slate-100 px-3 py-2 font-semibold text-slate-700 hover:bg-slate-200">Sebelumnya</a>
                    <span class="px-3 py-2 font-semibold">{{ pagination.current }} / {{ pagination.last }}</span>
                    <a v-if="pagination.next" :href="pagination.next" class="rounded-lg bg-slate-100 px-3 py-2 font-semibold text-slate-700 hover:bg-slate-200">Berikutnya</a>
                </div>
            </nav>
        </section>

        <div v-if="detail" class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4 backdrop-blur-xs" @click.self="detail = null">
            <section class="max-h-[88vh] w-full max-w-2xl overflow-auto rounded-2xl bg-white shadow-2xl">
                <header class="flex justify-between border-b border-slate-100 p-5">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">{{ detail.event }}</h2>
                        <small class="text-slate-400">{{ detail.time }}</small>
                    </div>
                    <button class="grid h-9 w-9 place-items-center rounded-lg bg-slate-100 text-slate-600" @click="detail = null">
                        <XMarkIcon class="h-5 w-5" />
                    </button>
                </header>
                <dl class="grid grid-cols-[120px_1fr] gap-3 p-5 text-xs">
                    <template v-for="(value, key) in { Modul: detail.module, Pengguna: detail.user, Email: detail.email, IP: detail.ip, 'User Agent': detail.userAgent }" :key="key">
                        <dt class="font-bold text-slate-400">{{ key }}</dt>
                        <dd class="break-all text-slate-700">{{ value || '-' }}</dd>
                    </template>
                </dl>
                <div class="border-t border-slate-100 p-5">
                    <h3 class="text-sm font-bold text-slate-800">Context aman</h3>
                    <div v-for="(value, key) in detail.context" :key="key" class="mt-2 grid grid-cols-[140px_1fr] gap-3 rounded-lg bg-slate-50 p-3 text-xs">
                        <span class="text-slate-400">{{ key }}</span>
                        <b class="break-all text-slate-700">{{ typeof value === 'object' ? JSON.stringify(value) : value }}</b>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
