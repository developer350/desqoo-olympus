<script setup lang="ts">
interface Props {
    isActive: boolean;
}

defineProps<Props>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold"
        :class="
            isActive
                ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                : 'border-rose-200 bg-rose-50 text-rose-700'
        "
    >
        <span
            class="h-1.5 w-1.5 rounded-full"
            :class="isActive ? 'bg-emerald-600' : 'bg-rose-600'"
            aria-hidden="true"
        />
        {{ isActive ? 'Active' : 'Inactive' }}
    </span>
</template>
