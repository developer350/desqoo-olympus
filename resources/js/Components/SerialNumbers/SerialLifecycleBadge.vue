<script setup lang="ts">
import { computed } from 'vue';
import type { SerialLifecycleStatusValue } from '@/types/serialNumbers';

const props = defineProps<{
    status: SerialLifecycleStatusValue | string;
    label?: string;
}>();

const badgeClass = computed(() => {
    switch (props.status) {
        case 'available':
            return 'bg-emerald-50 text-emerald-700 ring-emerald-200';
        case 'reserved':
            return 'bg-amber-50 text-amber-700 ring-amber-200';
        case 'in_production':
            return 'bg-indigo-50 text-indigo-700 ring-indigo-200';
        case 'under_inspection':
            return 'bg-sky-50 text-sky-700 ring-sky-200';
        case 'in_transit':
            return 'bg-cyan-50 text-cyan-700 ring-cyan-200';
        case 'dispatched':
        case 'sold':
            return 'bg-blue-50 text-blue-700 ring-blue-200';
        case 'returned':
            return 'bg-purple-50 text-purple-700 ring-purple-200';
        case 'under_repair':
            return 'bg-orange-50 text-orange-700 ring-orange-200';
        case 'damaged':
            return 'bg-red-50 text-red-700 ring-red-200';
        case 'scrapped':
            return 'bg-slate-200 text-slate-700 ring-slate-300';
        case 'awaiting_receipt':
            return 'bg-yellow-50 text-yellow-700 ring-yellow-200';
        case 'created':
        default:
            return 'bg-slate-100 text-slate-700 ring-slate-200';
    }
});

const displayLabel = computed(() => {
    if (props.label) return props.label;
    return props.status
        .split('_')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
});
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset"
        :class="badgeClass"
    >
        {{ displayLabel }}
    </span>
</template>
