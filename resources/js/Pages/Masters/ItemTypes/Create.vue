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
import type { BreadcrumbItem } from '@/types/navigation';

defineProps<{
    nextCodePreview: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Item Type Master', href: routes.itemTypes },
    { label: 'Create' },
];

const form = reactive<ItemTypeFormState>({
    item_type_code: '',
    item_type_name: '',
    description: '',
    status_color: '#3B82F6',
    display_order: '',
    status: 'active',
    maintain_stock: true,
    allow_purchase: true,
    allow_production: false,
    allow_stock_issue: true,
    allow_stock_transfer: true,
    allow_stock_adjustment: true,
    allow_negative_stock: false,
    track_batch_lot: false,
    track_serial_number: false,
    can_be_used_as_bom_component: false,
    can_be_produced: false,
    can_be_used_in_production: false,
    can_be_dispatched: false,
    remarks: '',
});

const errors = ref<Record<string, string>>({});
const processing = ref(false);

function submit(saveAndAnother = false): void {
    processing.value = true;
    errors.value = {};

    router.post(
        routes.itemTypes,
        {
            ...form,
            display_order: form.display_order === '' ? 0 : Number(form.display_order),
            save_and_another: saveAndAnother,
        },
        {
            onSuccess: () => showSuccessToast('Item type created.'),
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
    <AppLayout title="Create Item Type" :breadcrumbs="breadcrumbs">
        <div class="mx-auto max-w-4xl space-y-6">
            <PageHeader
                title="Create Item Type"
                description="Define a new item type and configure its inventory and production rules."
            >
                <template #actions>
                    <Link
                        :href="routes.itemTypes"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        Back to List
                    </Link>
                </template>
            </PageHeader>

            <form class="space-y-6" @submit.prevent="submit(false)">
                <ItemTypeForm
                    :form="form"
                    :errors="errors"
                    :next-code-preview="nextCodePreview"
                />

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <Link
                        :href="routes.itemTypes"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Cancel
                    </Link>
                    <button
                        type="button"
                        class="rounded-lg border border-blue-300 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100 disabled:opacity-50"
                        :disabled="processing"
                        @click="submit(true)"
                    >
                        Save &amp; Add Another
                    </button>
                    <button
                        type="submit"
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-blue-700 disabled:opacity-50"
                        :disabled="processing"
                    >
                        {{ processing ? 'Saving...' : 'Create Item Type' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
