<script setup>
import { ref } from 'vue';
import Sidebar from './Sidebar.vue';
import Topbar from './Topbar.vue';

defineProps({ shell: { type: Object, required: true } });
const mobileOpen = ref(false);
const collapsed = ref(localStorage.getItem('vue-sidebar-collapsed') === 'true');
const setCollapsed = (value) => {
    collapsed.value = value;
    localStorage.setItem('vue-sidebar-collapsed', String(value));
    document.documentElement.classList.toggle('vue-sidebar-collapsed', value);
};
document.documentElement.classList.toggle('vue-sidebar-collapsed', collapsed.value);
</script>

<template>
    <Teleport to="#vue-sidebar">
        <Sidebar :shell="shell" :collapsed="collapsed" :mobile-open="mobileOpen" @close-mobile="mobileOpen = false" @toggle-collapse="setCollapsed(!collapsed)" />
    </Teleport>
    <Teleport to="#vue-topbar">
        <Topbar :shell="shell" :collapsed="collapsed" @toggle-mobile="mobileOpen = !mobileOpen" @toggle-collapse="setCollapsed(!collapsed)" />
    </Teleport>
</template>
