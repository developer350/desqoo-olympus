<script setup lang="ts">
import type { CategoryStatus } from '@/types/item-categories';

interface Props {
    status: CategoryStatus;
}

defineProps<Props>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold"
        :class="
            status === 'active'
                ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                : 'bg-slate-100 text-slate-600 border border-slate-200'
        "
    >
        <span
            class="h-1.5 w-1.5 rounded-full"
            :class="status === 'active' ? 'bg-emerald-600' : 'bg-slate-400'"
            aria-hidden="true"
        />
        {{ status === 'active' ? 'Active' : 'Inactive' }}
    </span>
</template>
