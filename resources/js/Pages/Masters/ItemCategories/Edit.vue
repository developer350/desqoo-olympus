<script setup lang="ts">
import { watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import CategoryForm from '@/Components/ItemCategories/CategoryForm.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    showErrorToast,
    showSuccessToast,
    showWarningToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type {
    ItemCategoryRecord,
    ItemTypeOption,
    ParentCategoryOption,
    UnitOption,
} from '@/types/item-categories';
import type { BreadcrumbItem } from '@/types/navigation';

interface Props {
    category: ItemCategoryRecord;
    parentOptions: ParentCategoryOption[];
    itemTypes: ItemTypeOption[];
    unitOptions: UnitOption[];
}

const props = defineProps<Props>();
const page = usePage();

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) {
            showSuccessToast(flash.success);
        } else if (flash?.warning) {
            showWarningToast(flash.warning);
        } else if (flash?.error) {
            showErrorToast(flash.error);
        }
    },
    { deep: true, immediate: true }
);

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Item Category Master', href: routes.itemCategories },
    { label: props.category.category_name, href: routes.itemCategoryShow(props.category.id) },
    { label: 'Edit' },
];
</script>

<template>
    <AppLayout
        :title="`Edit ${category.category_name}`"
        :breadcrumbs="breadcrumbs"
    >
        <div class="space-y-6">
            <PageHeader
                :title="`Edit Category: ${category.category_name}`"
                :subtitle="`Code: ${category.category_code} · Current Path: ${category.full_path}`"
            >
                <template #actions>
                    <Link
                        :href="routes.itemCategories"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        Back to Categories
                    </Link>
                </template>
            </PageHeader>

            <CategoryForm
                mode="edit"
                :category="category"
                :parent-options="parentOptions"
                :item-types="itemTypes"
                :unit-options="unitOptions"
            />
        </div>
    </AppLayout>
</template>
