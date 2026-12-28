<script setup lang="ts">
import { computed } from 'vue';
import { FolderPlus, Layers, X } from 'lucide-vue-next';
import CategoryForm from '@/Components/ItemCategories/CategoryForm.vue';
import type {
    ItemCategoryRecord,
    ItemTypeOption,
    ParentCategoryOption,
    UnitOption,
} from '@/types/item-categories';

interface Props {
    open: boolean;
    mode: 'create' | 'edit';
    category?: ItemCategoryRecord;
    nextCodePreview: string;
    parentOptions: ParentCategoryOption[];
    itemTypes: ItemTypeOption[];
    unitOptions: UnitOption[];
    preselectedParentId?: number | null;
}

const props = withDefaults(defineProps<Props>(), {
    category: undefined,
    preselectedParentId: null,
});

const emit = defineEmits<{
    close: [];
}>();

const title = computed(() =>
    props.mode === 'edit'
        ? `Edit Category: ${props.category?.category_name ?? ''}`
        : props.preselectedParentId
          ? 'Add Subcategory'
          : 'Add New Item Category'
);

const subtitle = computed(() =>
    props.mode === 'edit' && props.category
        ? `Code: ${props.category.category_code} · Current Path: ${props.category.full_path}`
        : 'Create a new item category and configure its default inventory tracking rules.'
);

const formKey = computed(() =>
    props.mode === 'edit'
        ? `edit-${props.category?.id ?? 'none'}`
        : `create-${props.preselectedParentId ?? 'root'}`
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
                            <FolderPlus v-if="mode === 'create'" class="h-5 w-5" aria-hidden="true" />
                            <Layers v-else class="h-5 w-5" aria-hidden="true" />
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
                    <CategoryForm
                        :key="formKey"
                        :mode="mode"
                        :category="category"
                        :next-code-preview="nextCodePreview"
                        :parent-options="parentOptions"
                        :item-types="itemTypes"
                        :unit-options="unitOptions"
                        :preselected-parent-id="preselectedParentId"
                        :is-modal="true"
                        @close="emit('close')"
                        @saved="emit('close')"
                    />
                </div>
            </div>
        </div>
    </Teleport>
</template>
