<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    type: string;
    label: string;
}>();

const toneClass = computed(() => {
    switch (props.type) {
        case 'heavy_duty':
            return 'bg-blue-50 text-blue-700 ring-blue-600/20';
        case 'medium_duty':
            return 'bg-indigo-50 text-indigo-700 ring-indigo-600/20';
        case 'light_duty':
            return 'bg-sky-50 text-sky-700 ring-sky-600/20';
        case 'pallet':
            return 'bg-amber-50 text-amber-800 ring-amber-600/20';
        case 'cantilever':
            return 'bg-purple-50 text-purple-700 ring-purple-600/20';
        case 'shelving':
            return 'bg-teal-50 text-teal-700 ring-teal-600/20';
        case 'bin':
            return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20';
        case 'mobile':
            return 'bg-rose-50 text-rose-700 ring-rose-600/20';
        default:
            return 'bg-slate-100 text-slate-700 ring-slate-500/20';
    }
});
</script>

<template>
    <span
        class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset"
        :class="toneClass"
    >
        {{ label }}
    </span>
</template>
