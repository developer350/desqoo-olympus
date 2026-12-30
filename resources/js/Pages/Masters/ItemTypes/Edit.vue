<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import ItemTypeForm, {
    type ItemTypeFormState,
} from '@/Components/ItemTypes/ItemTypeForm.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { ItemTypeRecord } from '@/types/item-types';
import type { BreadcrumbItem } from '@/types/navigation';

const props = defineProps<{
    itemType: ItemTypeRecord;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Item Type Master', href: routes.itemTypes },
    {
        label: props.itemType.item_type_name,
        href: routes.itemTypeShow(props.itemType.id),
    },
    { label: 'Edit' },
];

const form = reactive<ItemTypeFormState>({
    item_type_code: props.itemType.item_type_code,
    item_type_name: props.itemType.item_type_name,
    description: props.itemType.description ?? '',
    status_color: props.itemType.status_color ?? '#3B82F6',
    display_order: props.itemType.display_order,
    status: props.itemType.status,
    maintain_stock: props.itemType.maintain_stock,
    allow_purchase: props.itemType.allow_purchase,
    allow_production: props.itemType.allow_production,
    allow_stock_issue: props.itemType.allow_stock_issue,
    allow_stock_transfer: props.itemType.allow_stock_transfer,
    allow_stock_adjustment: props.itemType.allow_stock_adjustment,
    allow_negative_stock: props.itemType.allow_negative_stock,
    track_batch_lot: props.itemType.track_batch_lot,
    track_serial_number: props.itemType.track_serial_number,
    can_be_used_as_bom_component: props.itemType.can_be_used_as_bom_component,
    can_be_produced: props.itemType.can_be_produced,
    can_be_used_in_production: props.itemType.can_be_used_in_production,
    can_be_dispatched: props.itemType.can_be_dispatched,
    remarks: props.itemType.remarks ?? '',
});

const errors = ref<Record<string, string>>({});
const processing = ref(false);

function submit(): void {
    processing.value = true;
    errors.value = {};

    router.put(
        routes.itemTypeUpdate(props.itemType.id),
        {
            ...form,
            display_order: form.display_order === '' ? 0 : Number(form.display_order),
        },
        {
            onSuccess: () => showSuccessToast('Item type updated.'),
            onError: (errs) => {
                errors.value = errs;
                showErrorToast(Object.values(errs)[0] ?? 'Please check the form for errors.');
            },
            onFinish: () => {
                processing.value = false;
            },
        }
    );
}
</script>

<template>
    <AppLayout :title="`Edit ${itemType.item_type_name}`" :breadcrumbs="breadcrumbs">
        <div class="mx-auto max-w-4xl space-y-6">
            <PageHeader
                :title="`Edit ${itemType.item_type_name}`"
                :description="`Update configuration for ${itemType.item_type_code}.`"
            >
                <template #actions>
                    <Link
                        :href="routes.itemTypeShow(itemType.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        Back to Details
                    </Link>
                </template>
            </PageHeader>

            <form class="space-y-6" @submit.prevent="submit">
                <ItemTypeForm
                    :form="form"
                    :errors="errors"
                    :is-edit="true"
                    :system-key="itemType.system_key"
                />

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <Link
                        :href="routes.itemTypeShow(itemType.id)"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Cancel
                    </Link>
                    <button
                        type="submit"
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-blue-700 disabled:opacity-50"
                        :disabled="processing"
                    >
                        {{ processing ? 'Saving...' : 'Save Changes' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
