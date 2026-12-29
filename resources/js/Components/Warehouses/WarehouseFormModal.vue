<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue';
import { X } from 'lucide-vue-next';
import WarehouseForm from '@/Components/Warehouses/WarehouseForm.vue';
import type { WarehouseRecord, WarehouseTypeOption } from '@/types/warehouses';

interface Props {
    open: boolean;
    mode: 'create' | 'edit';
    warehouse?: WarehouseRecord;
    nextCodePreview?: string;
    warehouseTypes: WarehouseTypeOption[];
}

const props = defineProps<Props>();

const emit = defineEmits<{
    close: [];
    saved: [];
}>();

const closeButtonRef = ref<HTMLButtonElement | null>(null);
const previouslyFocused = ref<HTMLElement | null>(null);

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.open) {
        emit('close');
    }
}

watch(
    () => props.open,
    async (isOpen) => {
        if (isOpen) {
            previouslyFocused.value = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', handleKeydown);
            await nextTick();
            closeButtonRef.value?.focus();
        } else {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', handleKeydown);
            previouslyFocused.value?.focus();
            previouslyFocused.value = null;
        }
    }
);

onUnmounted(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        :aria-label="mode === 'create' ? 'Create Warehouse' : 'Edit Warehouse'"
        @click.self="emit('close')"
    >
        <div class="flex max-h-[92vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        {{ mode === 'create' ? 'Create Warehouse' : `Edit ${warehouse?.warehouse_name}` }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        {{ mode === 'create' ? 'MAST-005 · Add a new warehouse or store location.' : warehouse?.warehouse_code }}
                    </p>
                </div>
                <button
                    ref="closeButtonRef"
                    type="button"
                    aria-label="Close modal"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    @click="emit('close')"
                >
                    <X class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div class="overflow-y-auto p-6">
                <WarehouseForm
                    :key="`${mode}-${warehouse?.id ?? 'new'}`"
                    :mode="mode"
                    :warehouse="warehouse"
                    :next-code-preview="nextCodePreview"
                    :warehouse-types="warehouseTypes"
                    :is-modal="true"
                    @close="emit('close')"
                    @saved="emit('saved')"
                />
            </div>
        </div>
    </div>
</template>
