<script setup lang="ts">
import { computed } from 'vue';
import { Ruler, Scale, X } from 'lucide-vue-next';
import UnitForm from '@/Components/Units/UnitForm.vue';
import type { BaseUnitOption, UnitRecord } from '@/types/units';

interface Props {
    open: boolean;
    mode: 'create' | 'edit';
    unit?: UnitRecord;
    nextCodePreview: string;
    baseUnitOptions: BaseUnitOption[];
}

const props = withDefaults(defineProps<Props>(), {
    unit: undefined,
});

const emit = defineEmits<{
    close: [];
    saved: [mode: 'create' | 'edit'];
}>();

const title = computed(() =>
    props.mode === 'edit'
        ? `Edit Unit: ${props.unit?.unit_name ?? ''}`
        : 'Add New Unit of Measurement'
);

const subtitle = computed(() =>
    props.mode === 'edit' && props.unit
        ? `Code: ${props.unit.unit_code} · Symbol: ${props.unit.unit_symbol}`
        : 'Define a new base or derived measurement unit with conversion factor and precision.'
);

const formKey = computed(() =>
    props.mode === 'edit'
        ? `edit-${props.unit?.id ?? 'none'}`
        : 'create'
);
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            @click.self="emit('close')"
        >
            <div
                role="dialog"
                aria-modal="true"
                :aria-label="title"
                class="flex max-h-[92vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 shadow-2xl"
            >
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 bg-white px-6 py-4">
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                            <Ruler v-if="mode === 'create'" class="h-5 w-5" aria-hidden="true" />
                            <Scale v-else class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-slate-900">
                                {{ title }}
                            </h2>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ subtitle }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Close modal"
                        class="rounded-lg p-1.5 text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-600"
                        @click="emit('close')"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto p-6">
                    <UnitForm
                        :key="formKey"
                        :mode="mode"
                        :unit="unit"
                        :next-code-preview="nextCodePreview"
                        :base-unit-options="baseUnitOptions"
                        :is-modal="true"
                        @close="emit('close')"
                        @saved="emit('saved', mode)"
                    />
                </div>
            </div>
        </div>
    </Teleport>
</template>
