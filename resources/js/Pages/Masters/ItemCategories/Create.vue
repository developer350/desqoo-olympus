<script setup lang="ts">
import { watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import CategoryForm from '@/Components/ItemCategories/CategoryForm.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type {
    ItemTypeOption,
    ParentCategoryOption,
    UnitOption,
} from '@/types/item-categories';
import type { BreadcrumbItem } from '@/types/navigation';

interface Props {
    nextCodePreview: string;
    parentOptions: ParentCategoryOption[];
    itemTypes: ItemTypeOption[];
    unitOptions: UnitOption[];
    preselectedParentId: number | null;
}

defineProps<Props>();

const page = usePage();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Item Category Master', href: routes.itemCategories },
    { label: 'Add Category' },
];

watch(
    () => page.props.flash?.success,
    (msg) => {
        if (msg) {
            showSuccessToast(msg);
        }
    },
    { immediate: true }
);
</script>

<template>
    <AppLayout
        title="Add Item Category"
        :breadcrumbs="breadcrumbs"
    >
        <div class="space-y-6">
            <PageHeader
                title="Add Item Category"
                subtitle="Create a new root category or subcategory under an existing active parent."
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
                mode="create"
                :next-code-preview="nextCodePreview"
                :parent-options="parentOptions"
                :item-types="itemTypes"
                :unit-options="unitOptions"
                :preselected-parent-id="preselectedParentId"
            />
        </div>
    </AppLayout>
</template>
