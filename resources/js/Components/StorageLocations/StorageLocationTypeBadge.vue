<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    type: string;
    label: string;
}>();

const badgeClass = computed(() => {
    switch (props.type) {
        case 'main_storage_area':
        case 'storage_zone':
            return 'bg-blue-50 text-blue-700 ring-blue-200';
        case 'receiving_area':
        case 'inspection_area':
            return 'bg-indigo-50 text-indigo-700 ring-indigo-200';
        case 'production_staging_area':
        case 'work_in_progress_area':
            return 'bg-amber-50 text-amber-700 ring-amber-200';
        case 'finished_goods_area':
        case 'packing_area':
        case 'dispatch_area':
            return 'bg-emerald-50 text-emerald-700 ring-emerald-200';
        case 'rejection_area':
        case 'scrap_area':
            return 'bg-rose-50 text-rose-700 ring-rose-200';
        case 'quarantine_area':
            return 'bg-purple-50 text-purple-700 ring-purple-200';
        default:
            return 'bg-slate-100 text-slate-700 ring-slate-200';
    }
});
</script>

<template>
    <span
        class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset"
        :class="badgeClass"
    >
        {{ label }}
    </span>
</template>
