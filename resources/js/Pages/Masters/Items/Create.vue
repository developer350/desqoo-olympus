<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import ItemForm from '@/Components/Items/ItemForm.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { ItemFormOptions } from '@/types/items';
import type { BreadcrumbItem } from '@/types/navigation';

defineProps<{
    formOptions: ItemFormOptions;
    nextCodePreview: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Item Master', href: routes.items },
    { label: 'Create Item' },
];
</script>

<template>
    <AppLayout title="Create Item" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Create Item"
                description="Register a new material, component, consumable, semi-finished, finished good, spare part, or packing material."
            >
                <template #actions>
                    <Link
                        :href="routes.items"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        Back to Items
                    </Link>
                </template>
            </PageHeader>

            <ItemForm
                mode="create"
                :form-options="formOptions"
                :next-code-preview="nextCodePreview"
            />
        </div>
    </AppLayout>
</template>
