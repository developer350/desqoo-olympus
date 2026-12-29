<script setup lang="ts">
import { computed } from 'vue';

interface Props {
    type: string;
    label: string;
}

const props = defineProps<Props>();

const badgeClass = computed(() => {
    switch (props.type) {
        case 'raw_material':
            return 'bg-amber-50 text-amber-700 border-amber-200';
        case 'component':
            return 'bg-indigo-50 text-indigo-700 border-indigo-200';
        case 'work_in_progress':
            return 'bg-blue-50 text-blue-700 border-blue-200';
        case 'finished_goods':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'packing_material':
            return 'bg-purple-50 text-purple-700 border-purple-200';
        case 'spare_parts':
            return 'bg-cyan-50 text-cyan-700 border-cyan-200';
        case 'scrap':
            return 'bg-rose-50 text-rose-700 border-rose-200';
        default:
            return 'bg-slate-100 text-slate-700 border-slate-200';
    }
});
</script>

<template>
    <span
        class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold"
        :class="badgeClass"
    >
        {{ label }}
    </span>
</template>
