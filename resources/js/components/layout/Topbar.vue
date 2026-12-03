<script setup>
import { Bars3Icon, BellIcon, ChevronDoubleLeftIcon, MoonIcon, SunIcon } from '@heroicons/vue/24/outline';
import { ref } from 'vue';

defineProps({ shell: { type: Object, required: true }, collapsed: Boolean });
const emit = defineEmits(['toggle-mobile', 'toggle-collapse']);
const dark = ref(document.documentElement.dataset.theme === 'dark');
const toggleTheme = () => {
    dark.value = !dark.value;
    document.documentElement.dataset.theme = dark.value ? 'dark' : 'light';
    localStorage.setItem('ee-theme', dark.value ? 'dark' : 'light');
};
</script>

<template>
    <header class="sticky top-0 z-30 flex h-20 items-center gap-3 border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur-xl md:px-7">
        <button class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-600 lg:hidden" @click="emit('toggle-mobile')"><Bars3Icon class="h-5 w-5" /></button>
        <button class="hidden h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-600 hover:bg-teal-50 hover:text-teal-700 lg:grid" @click="emit('toggle-collapse')"><ChevronDoubleLeftIcon class="h-5 w-5 transition-transform" :class="collapsed ? 'rotate-180' : ''" /></button>
        <div class="min-w-0 flex-1"><strong class="block truncate text-sm text-slate-900">{{ shell.pageTitle }}</strong><span class="block truncate text-[10px] text-slate-400">{{ shell.currentDate }}</span></div>
        <button class="relative grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-500"><BellIcon class="h-5 w-5" /><span class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-rose-500"></span></button>
        <button class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-500" @click="toggleTheme"><SunIcon v-if="dark" class="h-5 w-5" /><MoonIcon v-else class="h-5 w-5" /></button>
        <div class="hidden items-center gap-2 rounded-full bg-teal-50 py-1 pl-1 pr-3 sm:flex"><span class="grid h-8 w-8 place-items-center rounded-full bg-teal-600 text-[10px] font-bold text-white">{{ shell.user.initials }}</span><span class="text-[10px] text-slate-500">Halo, <strong class="text-teal-700">{{ shell.user.name.split(' ')[0] }}</strong></span></div>
    </header>
</template>
