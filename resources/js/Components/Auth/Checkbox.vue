<script setup lang="ts">
interface Props {
    id: string;
    label: string;
    modelValue: boolean;
}

defineProps<Props>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: boolean): void;
}>();

function onChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    emit('update:modelValue', target.checked);
}
</script>

<template>
    <label
        :for="id"
        class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 select-none"
    >
        <input
            :id="id"
            type="checkbox"
            :checked="modelValue"
            class="h-4 w-4 rounded border-[#52637A] bg-[#0B101D] accent-[#4DA8EA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 focus-visible:ring-offset-2 focus-visible:ring-offset-[#050811]"
            @change="onChange"
        />
        <span class="text-sm text-slate-300">{{ label }}</span>
    </label>
</template>
