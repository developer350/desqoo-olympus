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

interface RowError {
    column: string;
    message: string;
}

interface PreviewRow {
    row: number;
    valid: boolean;
    status_code: string;
    status_name: string;
    status: string;
    errors: RowError[];
}

interface InvalidRow {
    row: number;
    status_code: string;
    status_name: string;
    errors: RowError[];
    error_summary: string;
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
const previewStats = ref<{ total: number; valid: number; invalid: number } | null>(null);
const previewRows = ref<PreviewRow[]>([]);
const invalidRows = ref<InvalidRow[]>([]);
const uploadError = ref<string | null>(null);

function resetState(): void {
    selectedFile.value = null;
    previewToken.value = null;
    previewStats.value = null;
    previewRows.value = [];
    invalidRows.value = [];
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
    previewStats.value = null;
    previewRows.value = [];
    invalidRows.value = [];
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
        const { data } = await axios.post(routes.stockStatusesImportPreview, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        previewToken.value = data.token;
        previewStats.value = {
            total: data.total_rows,
            valid: data.valid_count,
            invalid: data.invalid_count,
        };
        previewRows.value = data.preview_rows ?? [];
        invalidRows.value = data.invalid_rows ?? [];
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
        const { data } = await axios.post(routes.stockStatusesImportConfirm, {
            token: previewToken.value,
        });
        showSuccessToast(data.message ?? 'Stock statuses imported successfully.');
        resetState();
        emit('imported');
        emit('close');
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            showErrorToast(
                error.response?.data?.errors?.token?.[0] ??
                    error.response?.data?.message ??
                    'Import confirmation failed.'
            );
        } else {
            showErrorToast('Import confirmation failed.');
        }
    } finally {
        isConfirming.value = false;
    }
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs"
        role="dialog"
        aria-modal="true"
        aria-label="Import Stock Statuses"
    >
        <div
            class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
        >
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                <div class="flex items-center gap-2.5">
                    <FileSpreadsheet class="h-5 w-5 text-blue-600" />
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">
                            Import Stock Statuses
                        </h2>
                        <p class="text-xs text-slate-500">
                            Upload a CSV or Excel (.xlsx) file. Blank status codes are auto-generated.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                    aria-label="Close import modal"
                    @click="handleClose"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <div class="flex-1 space-y-5 overflow-y-auto p-6">
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <div>
                        <p class="text-sm font-medium text-slate-900">
                            Download Import Template
                        </p>
                        <p class="text-xs text-slate-500">
                            Use the official template to ensure column headers match.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a
                            :href="`${routes.stockStatusesImportTemplate}?format=xlsx`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" />
                            XLSX Template
                        </a>
                        <a
                            :href="`${routes.stockStatusesImportTemplate}?format=csv`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" />
                            CSV Template
                        </a>
                    </div>
                </div>

                <div>
                    <label
                        for="ss-import-file"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Select File (.csv or .xlsx)
                    </label>
                    <div class="mt-1.5 flex items-center gap-3">
                        <input
                            id="ss-import-file"
                            type="file"
                            accept=".csv,.txt,.xlsx"
                            class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100"
                            @change="onFileChange"
                        />
                        <button
                            type="button"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                            :disabled="!selectedFile || isPreviewing"
                            @click="handlePreview"
                        >
                            <Upload class="h-3.5 w-3.5" />
                            {{ isPreviewing ? 'Validating...' : 'Validate & Preview' }}
                        </button>
                    </div>
                    <p v-if="uploadError" class="mt-2 text-xs text-rose-600">
                        {{ uploadError }}
                    </p>
                </div>

                <div v-if="previewStats" class="space-y-4">
                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                            <p class="text-xs text-slate-500">Total Rows</p>
                            <p class="text-lg font-semibold text-slate-900">
                                {{ previewStats.total }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3">
                            <p class="text-xs text-emerald-700">Valid Rows</p>
                            <p class="text-lg font-semibold text-emerald-800">
                                {{ previewStats.valid }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-rose-200 bg-rose-50 p-3">
                            <p class="text-xs text-rose-700">Invalid Rows</p>
                            <p class="text-lg font-semibold text-rose-800">
                                {{ previewStats.invalid }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="invalidRows.length > 0"
                        class="rounded-xl border border-rose-200 bg-rose-50/70 p-4"
                    >
                        <div class="flex items-center gap-2 text-xs font-semibold text-rose-800">
                            <AlertCircle class="h-4 w-4" />
                            Invalid Rows (will be skipped)
                        </div>
                        <ul class="mt-2 max-h-40 space-y-1 overflow-y-auto text-xs text-rose-700">
                            <li v-for="inv in invalidRows" :key="inv.row">
                                <span class="font-semibold">Row {{ inv.row }}:</span>
                                {{ inv.error_summary }}
                            </li>
                        </ul>
                    </div>

                    <div
                        v-if="previewRows.length > 0"
                        class="overflow-hidden rounded-xl border border-slate-200"
                    >
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th class="px-3 py-2 text-left font-semibold text-slate-600">Row</th>
                                    <th class="px-3 py-2 text-left font-semibold text-slate-600">Code</th>
                                    <th class="px-3 py-2 text-left font-semibold text-slate-600">Name</th>
                                    <th class="px-3 py-2 text-left font-semibold text-slate-600">Validation</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                <tr v-for="row in previewRows" :key="row.row">
                                    <td class="px-3 py-2 font-mono text-slate-600">{{ row.row }}</td>
                                    <td class="px-3 py-2 font-mono text-slate-800">{{ row.status_code }}</td>
                                    <td class="px-3 py-2 text-slate-900">{{ row.status_name || '—' }}</td>
                                    <td class="px-3 py-2">
                                        <span
                                            v-if="row.valid"
                                            class="inline-flex items-center gap-1 font-medium text-emerald-700"
                                        >
                                            <CheckCircle2 class="h-3.5 w-3.5" />
                                            Valid
                                        </span>
                                        <span v-else class="text-rose-600">
                                            {{ row.errors.map((e) => `[${e.column}] ${e.message}`).join(' ') }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="handleClose"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                    :disabled="!previewToken || !previewStats || previewStats.valid === 0 || isConfirming"
                    @click="handleConfirm"
                >
                    {{
                        isConfirming
                            ? 'Importing...'
                            : `Import ${previewStats?.valid ?? 0} Valid Row(s)`
                    }}
                </button>
            </div>
        </div>
    </div>
</template>
