<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue';
import axios from 'axios';
import { AlertCircle, CheckCircle2, Download, Upload, X } from 'lucide-vue-next';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { WarehouseImportPreviewResponse } from '@/types/warehouses';

interface Props {
    open: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    close: [];
    imported: [];
}>();

const selectedFile = ref<File | null>(null);
const isUploading = ref(false);
const isConfirming = ref(false);
const preview = ref<WarehouseImportPreviewResponse | null>(null);
const errorMessage = ref<string | null>(null);
const closeButtonRef = ref<HTMLButtonElement | null>(null);
const previouslyFocused = ref<HTMLElement | null>(null);

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.open) {
        closeModal();
    }
}

watch(
    () => props.open,
    async (isOpen) => {
        if (isOpen) {
            previouslyFocused.value = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', handleKeydown);
            await nextTick();
            closeButtonRef.value?.focus();
        } else {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', handleKeydown);
            previouslyFocused.value?.focus();
            previouslyFocused.value = null;
        }
    }
);

onUnmounted(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', handleKeydown);
});

function handleFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    selectedFile.value = input.files?.[0] ?? null;
    preview.value = null;
    errorMessage.value = null;
}

async function uploadAndPreview(): Promise<void> {
    if (!selectedFile.value) {
        return;
    }

    isUploading.value = true;
    errorMessage.value = null;

    const formData = new FormData();
    formData.append('file', selectedFile.value);

    try {
        const response = await axios.post<WarehouseImportPreviewResponse>(
            routes.warehousesImportPreview,
            formData,
            { headers: { 'Content-Type': 'multipart/form-data' } }
        );
        preview.value = response.data;
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            const msg =
                error.response?.data?.errors?.file?.[0] ??
                error.response?.data?.message ??
                'Failed to validate the uploaded file.';
            errorMessage.value = msg;
        } else {
            errorMessage.value = 'Unexpected error while reading the file.';
        }
    } finally {
        isUploading.value = false;
    }
}

async function confirmImport(): Promise<void> {
    if (!preview.value || preview.value.valid_count === 0) {
        return;
    }

    isConfirming.value = true;
    errorMessage.value = null;

    try {
        const response = await axios.post<{ message: string; imported_count: number }>(
            routes.warehousesImportConfirm,
            { import_token: preview.value.import_token }
        );
        showSuccessToast(response.data.message);
        resetState();
        emit('imported');
        emit('close');
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            const msg =
                error.response?.data?.errors?.import_token?.[0] ??
                error.response?.data?.message ??
                'Failed to import warehouses.';
            errorMessage.value = msg;
            showErrorToast(msg);
        }
    } finally {
        isConfirming.value = false;
    }
}

function resetState(): void {
    selectedFile.value = null;
    preview.value = null;
    errorMessage.value = null;
}

function closeModal(): void {
    resetState();
    emit('close');
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-label="Import Warehouses"
        @click.self="closeModal"
    >
        <div class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Import Warehouses</h2>
                    <p class="text-xs text-slate-500">
                        Upload an Excel (.xlsx) or CSV (.csv) file using the official warehouse template.
                    </p>
                </div>
                <button
                    ref="closeButtonRef"
                    type="button"
                    aria-label="Close import modal"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    @click="closeModal"
                >
                    <X class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-6 space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <div>
                        <p class="text-xs font-semibold text-slate-800">Download Import Template</p>
                        <p class="text-[11px] text-slate-500">
                            Leave Warehouse Code blank to auto-generate WH-XXX codes.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a
                            :href="`${routes.warehousesImportTemplate}?format=xlsx`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            XLSX Template
                        </a>
                        <a
                            :href="`${routes.warehousesImportTemplate}?format=csv`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            CSV Template
                        </a>
                    </div>
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <input
                        type="file"
                        accept=".xlsx,.csv"
                        class="block w-full text-xs text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100"
                        @change="handleFileChange"
                    />
                    <button
                        type="button"
                        :disabled="!selectedFile || isUploading"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                        @click="uploadAndPreview"
                    >
                        <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                        {{ isUploading ? 'Validating...' : 'Validate & Preview' }}
                    </button>
                </div>

                <div
                    v-if="errorMessage"
                    class="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700"
                >
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                    <span>{{ errorMessage }}</span>
                </div>

                <div v-if="preview" class="space-y-3">
                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-center">
                            <p class="text-[11px] font-semibold text-slate-500 uppercase">Total Rows</p>
                            <p class="mt-1 text-lg font-bold text-slate-900">{{ preview.total_rows }}</p>
                        </div>
                        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-center">
                            <p class="text-[11px] font-semibold text-emerald-700 uppercase">Valid</p>
                            <p class="mt-1 text-lg font-bold text-emerald-700">{{ preview.valid_count }}</p>
                        </div>
                        <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-center">
                            <p class="text-[11px] font-semibold text-rose-700 uppercase">Invalid</p>
                            <p class="mt-1 text-lg font-bold text-rose-700">{{ preview.invalid_count }}</p>
                        </div>
                    </div>

                    <div class="max-h-72 overflow-auto rounded-xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                            <thead class="bg-slate-50 font-semibold text-slate-600 sticky top-0">
                                <tr>
                                    <th class="px-3 py-2">Row</th>
                                    <th class="px-3 py-2">Code</th>
                                    <th class="px-3 py-2">Name</th>
                                    <th class="px-3 py-2">Type</th>
                                    <th class="px-3 py-2">City</th>
                                    <th class="px-3 py-2">Validation</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="row in preview.rows" :key="row.row_number">
                                    <td class="px-3 py-2 text-slate-500">{{ row.row_number }}</td>
                                    <td class="px-3 py-2 font-mono font-semibold">{{ row.warehouse_code }}</td>
                                    <td class="px-3 py-2 font-semibold text-slate-900">{{ row.warehouse_name }}</td>
                                    <td class="px-3 py-2">{{ row.warehouse_type }}</td>
                                    <td class="px-3 py-2">{{ row.city || '—' }}</td>
                                    <td class="px-3 py-2">
                                        <span
                                            v-if="row.is_valid"
                                            class="inline-flex items-center gap-1 font-semibold text-emerald-700"
                                        >
                                            <CheckCircle2 class="h-3.5 w-3.5" aria-hidden="true" />
                                            Valid
                                        </span>
                                        <div v-else class="text-rose-600">
                                            <p v-for="err in row.errors" :key="err">{{ err }}</p>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-4">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    @click="closeModal"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    :disabled="!preview || preview.valid_count === 0 || isConfirming"
                    class="rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                    @click="confirmImport"
                >
                    {{ isConfirming ? 'Importing...' : `Import ${preview?.valid_count ?? 0} Valid Row(s)` }}
                </button>
            </div>
        </div>
    </div>
</template>
