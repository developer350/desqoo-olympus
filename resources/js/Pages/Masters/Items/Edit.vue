<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import ItemForm from '@/Components/Items/ItemForm.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { ItemFormOptions, ItemRecord } from '@/types/items';
import type { BreadcrumbItem } from '@/types/navigation';

const props = defineProps<{
    item: ItemRecord;
    formOptions: ItemFormOptions;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Item Master', href: routes.items },
    { label: props.item.item_name, href: routes.itemShow(props.item.id) },
    { label: 'Edit' },
];
</script>

<template>
    <AppLayout :title="`Edit ${item.item_name}`" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="`Edit ${item.item_name}`"
                :description="`Item Code: ${item.item_code}`"
            >
                <template #actions>
                    <Link
                        :href="routes.itemShow(item.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        Back to Details
                    </Link>
                </template>
            </PageHeader>

            <ItemForm
                mode="edit"
                :item="item"
                :form-options="formOptions"
            />
        </div>
    </AppLayout>
</template>
