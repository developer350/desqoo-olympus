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

defineProps<{
    nextCodePreview: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Stock Status Master', href: routes.stockStatuses },
    { label: 'Create' },
];

const form = reactive<StockStatusFormState>({
    status_code: '',
    status_name: '',
    description: '',
    status_color: '#10B981',
    display_order: '',
    status: 'active',
    available_for_production: false,
    available_for_stock_issue: false,
    available_for_transfer: false,
    available_for_dispatch: false,
    allow_stock_reservation: false,
    requires_quality_inspection: false,
    requires_approval_to_release: false,
    allow_stock_adjustment: false,
    remarks: '',
});

const errors = ref<Record<string, string>>({});
const processing = ref(false);

function submit(saveAndAnother = false): void {
    processing.value = true;
    errors.value = {};

    router.post(
        routes.stockStatuses,
        {
            ...form,
            display_order: form.display_order === '' ? 0 : Number(form.display_order),
            save_and_another: saveAndAnother,
        },
        {
            onSuccess: () => showSuccessToast('Stock status created.'),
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
    <AppLayout title="Create Stock Status" :breadcrumbs="breadcrumbs">
        <div class="mx-auto max-w-4xl space-y-6">
            <PageHeader
                title="Create Stock Status"
                description="Define a new stock status and configure its inventory permissions."
            >
                <template #actions>
                    <Link
                        :href="routes.stockStatuses"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        Back to List
                    </Link>
                </template>
            </PageHeader>

            <form class="space-y-6" @submit.prevent="submit(false)">
                <StockStatusForm
                    :form="form"
                    :errors="errors"
                    :next-code-preview="nextCodePreview"
                />

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <Link
                        :href="routes.stockStatuses"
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
                        {{ processing ? 'Saving...' : 'Create Stock Status' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
