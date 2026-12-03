<script setup>
import { computed } from 'vue';

const props = defineProps({ values: { type: Array, default: () => [] }, color: { type: String, default: '#0d9488' } });
const points = computed(() => {
    const values = props.values.map(Number);
    if (!values.length) return '';
    const min = Math.min(...values);
    const max = Math.max(...values);
    const range = Math.max(1, max - min);
    return values.map((value, index) => `${values.length === 1 ? 50 : index / (values.length - 1) * 100},${38 - (value - min) / range * 32}`).join(' ');
});
</script>

<template><svg viewBox="0 0 100 42" class="h-12 w-full" preserveAspectRatio="none" aria-hidden="true"><polyline :points="points" fill="none" :stroke="color" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" /></svg></template>
