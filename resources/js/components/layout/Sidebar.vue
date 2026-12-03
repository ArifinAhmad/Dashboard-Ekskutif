<script setup>
import { computed, ref } from 'vue';
import { ArrowRightOnRectangleIcon, ChevronDownIcon, HomeIcon, MagnifyingGlassIcon, ShieldCheckIcon, XMarkIcon } from '@heroicons/vue/24/outline';

const props = defineProps({ shell: { type: Object, required: true }, collapsed: Boolean, mobileOpen: Boolean });
const emit = defineEmits(['close-mobile', 'toggle-collapse']);
const query = ref('');
const openGroups = ref(new Set(props.shell.groups.filter((group) => group.active).map((group) => group.key)));
const filteredGroups = computed(() => props.shell.groups.map((group) => ({ ...group, items: group.items.filter((item) => `${group.label} ${item.label}`.toLowerCase().includes(query.value.toLowerCase())) })).filter((group) => group.items.length));
const showModuleHeading = (items, index) => new Set(items.map((item) => item.module)).size > 1 && (index === 0 || items[index - 1].module !== items[index].module);
const toggleGroup = (key) => {
    const next = new Set(openGroups.value);
    next.has(key) ? next.delete(key) : next.add(key);
    openGroups.value = next;
};
</script>

<template>
    <div v-if="mobileOpen" class="fixed inset-0 z-40 bg-slate-950/35 backdrop-blur-sm lg:hidden" @click="emit('close-mobile')"></div>
    <aside id="sidebar" class="vue-sidebar fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-slate-200 bg-white transition-transform duration-200 lg:sticky lg:top-0 lg:z-20 lg:h-screen" :class="[mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0', collapsed ? 'lg:w-20' : 'lg:w-72']">
        <div class="flex h-20 items-center gap-3 border-b border-slate-100 px-4" :class="collapsed ? 'lg:justify-center' : ''">
            <a :href="shell.dashboard.href" class="flex min-w-0 items-center gap-3">
                <img v-if="shell.brand.logoUrl" :src="shell.brand.logoUrl" :alt="shell.brand.hospital" class="h-11 w-11 rounded-xl object-contain">
                <span v-else class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-teal-600 text-white"><ShieldCheckIcon class="h-6 w-6" /></span>
                <span v-show="!collapsed" class="min-w-0"><strong class="block truncate text-sm text-slate-900">{{ shell.brand.application }}</strong><small class="block truncate text-[10px] uppercase tracking-wider text-slate-400">{{ shell.brand.hospital }}</small></span>
            </a>
            <button class="ml-auto grid h-9 w-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 lg:hidden" @click="emit('close-mobile')"><XMarkIcon class="h-5 w-5" /></button>
        </div>
        <label v-show="!collapsed" class="mx-4 mt-4 flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3"><MagnifyingGlassIcon class="h-4 w-4 text-slate-400" /><input v-model="query" class="h-10 min-w-0 flex-1 border-0 bg-transparent text-xs outline-none" placeholder="Cari menu..."></label>
        <nav class="mt-4 flex-1 space-y-1 overflow-y-auto px-3 pb-5">
            <a v-if="shell.dashboard.visible" :href="shell.dashboard.href" class="vue-nav-item" :class="[shell.dashboard.active ? 'active' : '', collapsed ? 'justify-center' : '']" @click="emit('close-mobile')"><HomeIcon class="h-5 w-5 shrink-0" /><span v-show="!collapsed">Dashboard</span></a>
            <div v-for="group in filteredGroups" :key="group.key" class="rounded-xl">
                <button class="vue-nav-item w-full" :class="[group.active ? 'text-teal-700' : '', collapsed ? 'justify-center' : '']" @click="toggleGroup(group.key)"><span class="grid h-5 w-5 shrink-0 place-items-center rounded-md bg-slate-100 text-[10px] font-black text-slate-500">{{ group.label.slice(0, 1) }}</span><span v-show="!collapsed" class="flex-1 text-left">{{ group.label }}</span><ChevronDownIcon v-show="!collapsed" class="h-4 w-4 transition-transform" :class="openGroups.has(group.key) ? 'rotate-180' : ''" /></button>
                <div v-show="!collapsed && openGroups.has(group.key)" class="ml-4 border-l border-slate-200 pl-3">
                    <template v-for="(item, index) in group.items" :key="item.href"><span v-if="showModuleHeading(group.items, index)" class="mt-3 block px-3 text-[8px] font-black uppercase tracking-[.13em] text-slate-400">{{ item.moduleLabel }}</span><a :href="item.href" class="my-1 flex items-center justify-between rounded-lg px-3 py-2 text-xs font-medium text-slate-500 hover:bg-teal-50 hover:text-teal-700" :class="item.active ? 'bg-teal-50 text-teal-700' : ''" @click="emit('close-mobile')"><span>{{ item.label }}</span><small v-if="item.badge" class="text-[8px] uppercase">{{ item.badge }}</small></a></template>
                </div>
            </div>
            <div v-if="shell.administration.length && !collapsed" class="pt-4"><span class="px-3 text-[9px] font-black uppercase tracking-[.18em] text-slate-400">Administrasi</span><a v-for="item in shell.administration" :key="item.href" :href="item.href" class="mt-1 block rounded-lg px-3 py-2 text-xs font-semibold text-slate-500 hover:bg-rose-50 hover:text-rose-600" :class="item.active ? 'bg-rose-50 text-rose-600' : ''">{{ item.label }}</a></div>
        </nav>
        <div class="border-t border-slate-100 p-3"><div class="flex items-center gap-3 rounded-xl bg-slate-50 p-2" :class="collapsed ? 'justify-center' : ''"><span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-teal-600 text-xs font-bold text-white">{{ shell.user.initials }}</span><span v-show="!collapsed" class="min-w-0 flex-1"><strong class="block truncate text-xs text-slate-800">{{ shell.user.name }}</strong><small class="block truncate text-[9px] text-slate-400">{{ shell.user.email }}</small></span><form v-show="!collapsed" :action="shell.logoutUrl" method="POST"><input type="hidden" name="_token" :value="shell.csrfToken"><button class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-rose-50 hover:text-rose-500" aria-label="Keluar"><ArrowRightOnRectangleIcon class="h-4 w-4" /></button></form></div></div>
    </aside>
</template>
