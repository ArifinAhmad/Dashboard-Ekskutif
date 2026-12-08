<script setup>
import { reactive, ref } from 'vue';
import { ArrowUpTrayIcon, BuildingOffice2Icon } from '@heroicons/vue/24/outline';

const props = defineProps({
    csrf: String,
    logoUrl: String,
    hospital: Object,
    updateUrl: String,
    errors: Array,
});

const form = reactive({ ...props.hospital });
const preview = ref(props.logoUrl);

const pick = (event) => {
    const file = event.target.files?.[0];
    if (file) preview.value = URL.createObjectURL(file);
};
</script>

<template>
    <div class="space-y-6">
        <section class="rounded-3xl bg-gradient-to-r from-emerald-700 to-teal-500 p-7 text-white shadow-xl">
            <span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-black uppercase tracking-[.16em]">Administrasi</span>
            <h1 class="mt-3 text-3xl font-bold">Branding Aplikasi</h1>
            <p class="mt-2 text-sm text-white/80">Kelola identitas rumah sakit dan logo global.</p>
        </section>

        <div v-if="errors?.length" class="rounded-xl bg-rose-50 p-4 text-sm text-rose-700">
            {{ errors.join(' · ') }}
        </div>

        <form :action="updateUrl" method="POST" enctype="multipart/form-data" class="grid gap-5 lg:grid-cols-[.7fr_1.3fr]">
            <input type="hidden" name="_token" :value="csrf">
            <input type="hidden" name="_method" value="PUT">

            <article class="rounded-2xl bg-white p-6 shadow-sm">
                <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Pratinjau</p>
                <div class="mt-5 grid place-items-center rounded-2xl bg-teal-50/70 p-8">
                    <img v-if="preview" :src="preview" class="h-32 w-32 object-contain" alt="Logo rumah sakit">
                    <BuildingOffice2Icon v-else class="h-24 w-24 text-teal-600" />
                    <strong class="mt-4 text-center text-xl text-slate-900">{{ form.name }}</strong>
                    <small class="mt-2 text-center text-slate-500">{{ form.address }}</small>
                </div>
                <label class="mt-4 flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-slate-100 p-3 text-xs font-bold text-slate-700 transition hover:bg-slate-200">
                    <ArrowUpTrayIcon class="h-4 w-4" />
                    <span>Pilih Logo</span>
                    <input name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="pick">
                </label>
            </article>

            <article class="rounded-2xl bg-white p-6 shadow-sm">
                <h2 class="text-xl font-bold text-slate-900">Informasi Institusi</h2>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Nama
                        <input v-model="form.name" name="name" required class="rounded-xl border border-slate-200 p-3 text-slate-800">
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Telepon
                        <input v-model="form.phone" name="phone" class="rounded-xl border border-slate-200 p-3 text-slate-800">
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600 sm:col-span-2">
                        Alamat
                        <textarea v-model="form.address" name="address" rows="4" class="rounded-xl border border-slate-200 p-3 text-slate-800"></textarea>
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Email
                        <input v-model="form.email" name="email" type="email" class="rounded-xl border border-slate-200 p-3 text-slate-800">
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Website
                        <input v-model="form.website" name="website" type="url" class="rounded-xl border border-slate-200 p-3 text-slate-800">
                    </label>
                </div>
                <button class="mt-6 rounded-xl bg-teal-600 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-teal-700">
                    Simpan Branding
                </button>
            </article>
        </form>
    </div>
</template>
