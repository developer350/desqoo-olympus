<script setup lang="ts">
import type { StorageLocationStatus } from '@/types/storage-locations';

defineProps<{
    status: StorageLocationStatus;
}>();
</script>

<template>
    <span
        v-if="status === 'active'"
        class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200 ring-inset"
    >
        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true" />
        Active
    </span>
    <span
        v-else
        class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-slate-200 ring-inset"
    >
        <span class="h-1.5 w-1.5 rounded-full bg-slate-400" aria-hidden="true" />
        Inactive
    </span>
</template>
