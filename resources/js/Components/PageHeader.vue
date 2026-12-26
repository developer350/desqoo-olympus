<script setup lang="ts">
interface Props {
    title: string;
    subtitle?: string;
    badge?: string;
}

defineProps<Props>();
</script>

<template>
    <div
        class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
    >
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">
                    {{ title }}
                </h1>
                <span
                    v-if="badge"
                    class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700"
                >
                    {{ badge }}
                </span>
            </div>
            <p v-if="subtitle" class="mt-1 text-sm text-slate-500">
                {{ subtitle }}
            </p>
        </div>

        <div v-if="$slots.actions" class="flex items-center gap-2.5">
            <slot name="actions" />
        </div>
    </div>
</template>
