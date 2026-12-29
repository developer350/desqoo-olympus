<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StockStatusForm, {
    type StockStatusFormState,
} from '@/Components/StockStatuses/StockStatusForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type { StockStatusRecord } from '@/types/stock-statuses';

const props = defineProps<{
    stockStatus: StockStatusRecord;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Stock Status Master', href: routes.stockStatuses },
    {
        label: props.stockStatus.status_name,
        href: routes.stockStatusShow(props.stockStatus.id),
    },
    { label: 'Edit' },
];

const form = reactive<StockStatusFormState>({
    status_code: props.stockStatus.status_code,
    status_name: props.stockStatus.status_name,
    description: props.stockStatus.description ?? '',
    status_color: props.stockStatus.status_color ?? '#10B981',
    display_order: props.stockStatus.display_order,
    status: props.stockStatus.status,
    available_for_production: props.stockStatus.available_for_production,
    available_for_stock_issue: props.stockStatus.available_for_stock_issue,
    available_for_transfer: props.stockStatus.available_for_transfer,
    available_for_dispatch: props.stockStatus.available_for_dispatch,
    allow_stock_reservation: props.stockStatus.allow_stock_reservation,
    requires_quality_inspection: props.stockStatus.requires_quality_inspection,
    requires_approval_to_release: props.stockStatus.requires_approval_to_release,
    allow_stock_adjustment: props.stockStatus.allow_stock_adjustment,
    remarks: props.stockStatus.remarks ?? '',
});

const errors = ref<Record<string, string>>({});
const processing = ref(false);

function submit(): void {
    processing.value = true;
    errors.value = {};

    router.put(
        routes.stockStatusUpdate(props.stockStatus.id),
        {
            ...form,
            display_order: form.display_order === '' ? 0 : Number(form.display_order),
        },
        {
            onSuccess: () => showSuccessToast('Stock status updated.'),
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
    <AppLayout :title="`Edit ${stockStatus.status_name}`" :breadcrumbs="breadcrumbs">
        <div class="mx-auto max-w-4xl space-y-6">
            <PageHeader
                :title="`Edit ${stockStatus.status_name}`"
                :description="`Update configuration for ${stockStatus.status_code}.`"
            >
                <template #actions>
                    <Link
                        :href="routes.stockStatusShow(stockStatus.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        Back to Details
                    </Link>
                </template>
            </PageHeader>

            <form class="space-y-6" @submit.prevent="submit">
                <StockStatusForm
                    :form="form"
                    :errors="errors"
                    :is-edit="true"
                />

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <Link
                        :href="routes.stockStatusShow(stockStatus.id)"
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
