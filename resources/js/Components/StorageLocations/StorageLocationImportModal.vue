<script setup lang="ts">
import { ref } from 'vue';
import axios from 'axios';
import {
    AlertCircle,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Upload,
    X,
} from 'lucide-vue-next';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';

interface PreviewRow {
    row_number: number;
    valid: boolean;
    errors: string[];
    data: {
        location_code: string;
        location_name: string;
        warehouse_code: string;
        location_type_label: string;
        status: string;
    };
}

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'imported'): void;
}>();

const selectedFile = ref<File | null>(null);
const isPreviewing = ref(false);
const isConfirming = ref(false);
const previewToken = ref<string | null>(null);
const previewSummary = ref<{ total: number; valid: number; invalid: number } | null>(null);
const previewRows = ref<PreviewRow[]>([]);
const uploadError = ref<string | null>(null);

function resetState(): void {
    selectedFile.value = null;
    previewToken.value = null;
    previewSummary.value = null;
    previewRows.value = [];
    uploadError.value = null;
}

function handleClose(): void {
    resetState();
    emit('close');
}

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    selectedFile.value = input.files?.[0] ?? null;
    uploadError.value = null;
    previewToken.value = null;
    previewSummary.value = null;
    previewRows.value = [];
}

async function handlePreview(): Promise<void> {
    if (!selectedFile.value) {
        uploadError.value = 'Please select a CSV or XLSX file to preview.';
        return;
    }

    isPreviewing.value = true;
    uploadError.value = null;

    try {
        const formData = new FormData();
        formData.append('file', selectedFile.value);
        const { data } = await axios.post(routes.storageLocationsImportPreview, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        previewToken.value = data.token;
        previewSummary.value = data.summary;
        previewRows.value = data.rows;
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            uploadError.value =
                error.response?.data?.errors?.file?.[0] ??
                error.response?.data?.message ??
                'Failed to parse import file.';
        } else {
            uploadError.value = 'Failed to parse import file.';
        }
    } finally {
        isPreviewing.value = false;
    }
}

async function handleConfirm(): Promise<void> {
    if (!previewToken.value) return;
    isConfirming.value = true;

    try {
        const { data } = await axios.post(routes.storageLocationsImportConfirm, {
            token: previewToken.value,
        });
        showSuccessToast(
            `Imported ${data.imported} storage location(s)` +
                (data.skipped > 0 ? ` (${data.skipped} skipped).` : '.')
        );
        resetState();
        emit('imported');
        emit('close');
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            showErrorToast(
                error.response?.data?.message ?? 'Import failed. Please try again.'
            );
        } else {
            showErrorToast('Import failed. Please try again.');
        }
    } finally {
        isConfirming.value = false;
    }
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4"
        @click.self="handleClose"
    >
        <div
            class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl"
            role="dialog"
            aria-modal="true"
            aria-label="Import Storage Locations"
        >
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <div class="flex items-center gap-2.5">
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-700">
                        <FileSpreadsheet class="h-4 w-4" aria-hidden="true" />
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">
                            Import Storage Locations
                        </h2>
                        <p class="text-xs text-slate-500">
                            Upload CSV or XLSX using the standard template.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    aria-label="Close import modal"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                    @click="handleClose"
                >
                    <X class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto p-5">
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-xs">
                    <span class="text-slate-600">
                        Download a sample template with required columns and valid formats.
                    </span>
                    <div class="flex items-center gap-2">
                        <a
                            :href="`${routes.storageLocationsImportTemplate}?format=xlsx`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            XLSX Template
                        </a>
                        <a
                            :href="`${routes.storageLocationsImportTemplate}?format=csv`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            CSV Template
                        </a>
                    </div>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <input
                        type="file"
                        accept=".csv,.txt,.xlsx"
                        aria-label="Choose spreadsheet file"
                        class="block w-full rounded-lg border border-slate-200 text-xs text-slate-700 file:mr-3 file:rounded-l-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200"
                        @change="onFileChange"
                    />
                    <button
                        type="button"
                        :disabled="!selectedFile || isPreviewing"
                        class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                        @click="handlePreview"
                    >
                        <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                        {{ isPreviewing ? 'Validating...' : 'Preview & Validate' }}
                    </button>
                </div>

                <div
                    v-if="uploadError"
                    class="flex items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700"
                >
                    <AlertCircle class="h-4 w-4 shrink-0" aria-hidden="true" />
                    {{ uploadError }}
                </div>

                <div v-if="previewSummary" class="space-y-3">
                    <div class="flex flex-wrap items-center gap-3 text-xs font-semibold">
                        <span class="rounded-md bg-slate-100 px-2.5 py-1 text-slate-700">
                            Total: {{ previewSummary.total }}
                        </span>
                        <span class="rounded-md bg-emerald-50 px-2.5 py-1 text-emerald-700">
                            Valid: {{ previewSummary.valid }}
                        </span>
                        <span class="rounded-md bg-rose-50 px-2.5 py-1 text-rose-700">
                            Invalid: {{ previewSummary.invalid }}
                        </span>
                    </div>

                    <div class="max-h-64 overflow-auto rounded-lg border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                            <thead class="bg-slate-50 font-semibold text-slate-600">
                                <tr>
                                    <th class="px-3 py-2">Row</th>
                                    <th class="px-3 py-2">Name</th>
                                    <th class="px-3 py-2">Warehouse</th>
                                    <th class="px-3 py-2">Type</th>
                                    <th class="px-3 py-2">Validation</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="row in previewRows" :key="row.row_number">
                                    <td class="px-3 py-2 font-mono text-slate-500">
                                        #{{ row.row_number }}
                                    </td>
                                    <td class="px-3 py-2 font-medium text-slate-900">
                                        {{ row.data.location_name || '—' }}
                                    </td>
                                    <td class="px-3 py-2 font-mono text-slate-700">
                                        {{ row.data.warehouse_code || '—' }}
                                    </td>
                                    <td class="px-3 py-2 text-slate-600">
                                        {{ row.data.location_type_label || '—' }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <span
                                            v-if="row.valid"
                                            class="inline-flex items-center gap-1 font-semibold text-emerald-700"
                                        >
                                            <CheckCircle2 class="h-3.5 w-3.5" aria-hidden="true" />
                                            Valid
                                        </span>
                                        <span v-else class="text-rose-600">
                                            {{ row.errors.join(' ') }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3.5">
                <button
                    type="button"
                    class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    @click="handleClose"
                >
                    Cancel
                </button>
                <button
                    v-if="previewToken && previewSummary && previewSummary.valid > 0"
                    type="button"
                    :disabled="isConfirming"
                    class="rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                    @click="handleConfirm"
                >
                    {{ isConfirming ? 'Importing...' : `Import ${previewSummary.valid} Valid Row(s)` }}
                </button>
            </div>
        </div>
    </div>
</template>
