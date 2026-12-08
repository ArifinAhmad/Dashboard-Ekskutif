<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import {
    ChartBarSquareIcon,
    PencilSquareIcon,
    PlusIcon,
    TrashIcon,
    XMarkIcon,
} from "@heroicons/vue/24/outline";
const props = defineProps({
    mode: String,
    surveyType: String,
    title: String,
    subtitle: String,
    filter: Object,
    rows: Array,
    storeUrl: String,
    csrf: String,
    errors: Array,
    oldInput: Object,
    oldRecordId: [String, Number],
});
const modal = ref(null);
const selected = ref(null);
const filterValue = ref(props.filter.value);
const indicator = reactive({
    period: props.filter.value,
    code: "",
    name: "",
    numerator: 0,
    denominator: 1,
    target: 100,
    target_direction: "minimum",
    notes: "",
});
const survey = reactive({
    year: Number(props.filter.value),
    quarter: 1,
    achievement_100: 0,
    respondents: 0,
});
const average = computed(() =>
    props.rows.length
        ? props.rows.reduce(
              (sum, row) =>
                  sum + Number(row.achievement ?? row.achievement_100 ?? 0),
              0,
          ) / props.rows.length
        : 0,
);
const open = (type, row = null) => {
    modal.value = type;
    selected.value = row;
    if (props.mode === "indicator") {
        Object.assign(
            indicator,
            row
                ? {
                      period: row.period,
                      code: row.code,
                      name: row.name,
                      numerator: row.numerator,
                      denominator: row.denominator,
                      target: row.target,
                      target_direction: row.target_direction,
                      notes: row.notes || "",
                  }
                : {
                      period: props.filter.value,
                      code: "",
                      name: "",
                      numerator: 0,
                      denominator: 1,
                      target: 100,
                      target_direction: "minimum",
                      notes: "",
                  },
        );
    } else {
        Object.assign(
            survey,
            row
                ? {
                      year: row.year,
                      quarter: row.quarter,
                      achievement_100: row.achievement_100,
                      respondents: row.respondents,
                  }
                : {
                      year: Number(props.filter.value),
                      quarter: 1,
                      achievement_100: 0,
                      respondents: 0,
                  },
        );
    }
};
const close = () => {
    modal.value = null;
    selected.value = null;
};
const applyFilter = () => {
    const params = new URLSearchParams({
        [props.filter.name]: filterValue.value,
    });
    window.location.assign(`${window.location.pathname}?${params}`);
};
onMounted(() => {
    if (!props.errors?.length) return;
    const row = props.rows.find(
        (item) => String(item.id) === String(props.oldRecordId),
    );
    open(row ? "edit" : "create", row || null);
    if (props.mode === "indicator")
        Object.assign(indicator, props.oldInput || {});
    else Object.assign(survey, props.oldInput || {});
});
</script>
<template>
    <div class="space-y-6">
        <section
            class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-violet-800 via-purple-700 to-fuchsia-600 p-7 text-white shadow-xl"
        >
            <span class="text-[10px] font-black uppercase tracking-[.16em]"
                >Input Mutu</span
            >
            <h1 class="mt-3 text-3xl font-bold">{{ title }}</h1>
            <p class="mt-2 text-sm text-white/80">{{ subtitle }}</p>
            <ChartBarSquareIcon
                class="absolute -bottom-8 right-8 h-44 w-44 text-white/10"
            />
        </section>
        <div
            v-if="errors?.length"
            class="rounded-xl bg-rose-50 p-4 text-sm text-rose-700"
        >
            {{ errors.join(" · ") }}
        </div>
        <section
            class="flex flex-col gap-3 rounded-2xl bg-white p-4 shadow-sm sm:flex-row sm:items-end sm:justify-between"
        >
            <label class="grid gap-1 text-xs font-semibold text-slate-600"
                >{{ filter.name === "period" ? "Periode" : "Tahun"
                }}<input
                    v-model="filterValue"
                    :type="filter.type"
                    class="h-11 rounded-xl border border-slate-200 px-3 text-slate-800"
            /></label>
            <div class="flex gap-2">
                <button
                    class="rounded-xl bg-slate-100 px-4 py-3 text-xs font-bold text-slate-700 hover:bg-slate-200"
                    @click="applyFilter"
                >
                    Tampilkan</button
                ><button
                    class="inline-flex items-center gap-2 rounded-xl bg-purple-600 px-4 py-3 text-xs font-bold text-white"
                    @click="open('create')"
                >
                    <PlusIcon class="h-4 w-4" />Tambah Data
                </button>
            </div>
        </section>
        <section class="grid gap-4 sm:grid-cols-3">
            <article
                v-for="item in [
                    ['Jumlah Data', rows.length],
                    ['Rata-rata', average.toFixed(2)],
                    ['Periode', filter.value],
                ]"
                :key="item[0]"
                class="rounded-2xl bg-white p-5 shadow-sm"
            >
                <span class="text-[10px] font-bold uppercase text-slate-400">{{
                    item[0]
                }}</span
                ><strong class="mt-2 block text-3xl text-slate-900">{{
                    item[1]
                }}</strong>
            </article>
        </section>
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[850px] text-left text-xs">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3">No.</th>
                            <th class="px-4 py-3">Periode</th>
                            <th v-if="mode === 'indicator'" class="px-4 py-3">
                                Kode / Indikator
                            </th>
                            <th class="px-4 py-3">Capaian</th>
                            <th v-if="mode === 'indicator'" class="px-4 py-3">
                                Target
                            </th>
                            <th v-else class="px-4 py-3">
                                Skala 4 / Responden
                            </th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, index) in rows"
                            :key="row.id"
                            class="border-t border-slate-100"
                        >
                            <td class="px-4 py-3">{{ index + 1 }}</td>
                            <td class="px-4 py-3">{{ row.periodLabel }}</td>
                            <td v-if="mode === 'indicator'" class="px-4 py-3">
                                <b>{{ row.code }}</b
                                ><small class="block text-slate-400">{{
                                    row.name
                                }}</small>
                            </td>
                            <td class="px-4 py-3 font-bold">
                                {{
                                    Number(
                                        row.achievement ?? row.achievement_100,
                                    ).toLocaleString("id-ID")
                                }}%
                            </td>
                            <td v-if="mode === 'indicator'" class="px-4 py-3">
                                {{
                                    row.target_direction === "maximum"
                                        ? "≤"
                                        : "≥"
                                }}
                                {{ row.target }}%
                            </td>
                            <td v-else class="px-4 py-3">
                                {{ row.achievement_4 }} /
                                {{
                                    Number(row.respondents).toLocaleString(
                                        "id-ID",
                                    )
                                }}
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="rounded-full px-2 py-1 text-[9px] font-bold"
                                    :class="
                                        mode === 'survey' || row.target_met
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-amber-50 text-amber-700'
                                    "
                                    >{{
                                        mode === "survey"
                                            ? "Tercatat"
                                            : row.target_met
                                              ? "Tercapai"
                                              : "Belum"
                                    }}</span
                                >
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex gap-2">
                                    <button
                                        class="rounded-lg bg-slate-100 p-2 text-slate-600 hover:bg-slate-200"
                                        @click="open('edit', row)"
                                    >
                                        <PencilSquareIcon class="h-4 w-4" />
                                    </button>
                                    <form :action="row.deleteUrl" method="POST">
                                        <input
                                            type="hidden"
                                            name="_token"
                                            :value="csrf"
                                        /><input
                                            type="hidden"
                                            name="_method"
                                            value="DELETE"
                                        /><button
                                            class="rounded-lg bg-rose-50 p-2 text-rose-600 hover:bg-rose-100"
                                        >
                                            <TrashIcon class="h-4 w-4" />
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td
                                colspan="8"
                                class="px-4 py-16 text-center text-slate-400"
                            >
                                Belum ada data pada periode ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <div
            v-if="modal"
            class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4"
            @click.self="close"
        >
            <form
                :action="selected?.updateUrl || storeUrl"
                method="POST"
                class="max-h-[90vh] w-full max-w-2xl overflow-auto rounded-2xl bg-white"
            >
                <input type="hidden" name="_token" :value="csrf" /><input
                    v-if="modal === 'edit'"
                    type="hidden"
                    name="_method"
                    value="PUT"
                />
                <input
                    v-if="modal === 'edit'"
                    type="hidden"
                    name="_record_id"
                    :value="selected.id"
                />
                <header class="flex justify-between border-b border-slate-100 p-5">
                    <h2 class="text-xl font-bold">
                        {{ modal === "edit" ? "Edit" : "Tambah" }} {{ title }}
                    </h2>
                    <button type="button" @click="close">
                        <XMarkIcon class="h-5 w-5" />
                    </button>
                </header>
                <div v-if="mode === 'indicator'" class="grid gap-3 p-5">
                    <input
                        v-model="indicator.period"
                        name="period"
                        type="month"
                        required
                        class="rounded-xl border border-slate-200 p-3"
                    /><input
                        v-model="indicator.code"
                        name="code"
                        required
                        placeholder="Kode indikator"
                        class="rounded-xl border border-slate-200 p-3"
                    /><input
                        v-model="indicator.name"
                        name="name"
                        required
                        placeholder="Nama indikator"
                        class="rounded-xl border border-slate-200 p-3"
                    /><input
                        v-model.number="indicator.numerator"
                        name="numerator"
                        type="number"
                        min="0"
                        required
                        placeholder="Numerator"
                        class="rounded-xl border border-slate-200 p-3"
                    /><input
                        v-model.number="indicator.denominator"
                        name="denominator"
                        type="number"
                        min="1"
                        required
                        placeholder="Denominator"
                        class="rounded-xl border border-slate-200 p-3"
                    /><input
                        v-model.number="indicator.target"
                        name="target"
                        type="number"
                        min="0"
                        max="100"
                        step=".01"
                        required
                        placeholder="Target"
                        class="rounded-xl border border-slate-200 p-3"
                    /><select
                        v-model="indicator.target_direction"
                        name="target_direction"
                        class="rounded-xl border border-slate-200 p-3"
                    >
                        <option value="minimum">Minimal</option>
                        <option value="maximum">Maksimal</option></select
                    ><textarea
                        v-model="indicator.notes"
                        name="notes"
                        rows="4"
                        placeholder="Catatan"
                        class="rounded-xl border border-slate-200 p-3"
                    ></textarea>
                </div>
                <div v-else class="grid gap-3 p-5">
                    <input
                        v-model.number="survey.year"
                        name="year"
                        type="number"
                        min="2000"
                        max="2100"
                        required
                        class="rounded-xl border border-slate-200 p-3"
                    /><select
                        v-model.number="survey.quarter"
                        name="quarter"
                        class="rounded-xl border border-slate-200 p-3"
                    >
                        <option
                            v-for="quarter in 4"
                            :key="quarter"
                            :value="quarter"
                        >
                            Triwulan {{ quarter }}
                        </option></select
                    ><input
                        v-model.number="survey.achievement_100"
                        name="achievement_100"
                        type="number"
                        min="0"
                        max="100"
                        step=".01"
                        required
                        placeholder="Capaian 100"
                        class="rounded-xl border border-slate-200 p-3"
                    /><input
                        :value="(survey.achievement_100 / 25).toFixed(2)"
                        readonly
                        class="rounded-xl border border-slate-200 bg-slate-50 p-3"
                    /><input
                        v-model.number="survey.respondents"
                        name="respondents"
                        type="number"
                        min="0"
                        required
                        placeholder="Responden"
                        class="rounded-xl border border-slate-200 p-3"
                    />
                </div>
                <footer class="flex justify-end gap-2 border-t border-slate-100 p-4">
                    <button
                        type="button"
                        class="rounded-xl bg-slate-100 px-4 py-2 text-slate-700 hover:bg-slate-200"
                        @click="close"
                    >
                        Batal</button
                    ><button
                        class="rounded-xl bg-purple-600 px-5 py-2 font-bold text-white"
                    >
                        Simpan
                    </button>
                </footer>
            </form>
        </div>
    </div>
</template>
