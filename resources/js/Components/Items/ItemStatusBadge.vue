<script setup lang="ts">
import type { ItemStatus } from '@/types/items';

defineProps<{
    status: ItemStatus;
}>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset"
        :class="
            status === 'active'
                ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20'
                : 'bg-slate-100 text-slate-600 ring-slate-500/20'
        "
    >
        <span
            class="h-1.5 w-1.5 rounded-full"
            :class="status === 'active' ? 'bg-emerald-500' : 'bg-slate-400'"
            aria-hidden="true"
        />
        {{ status === 'active' ? 'Active' : 'Inactive' }}
    </span>
</template>
