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
    rack_code: string;
    rack_name: string;
    warehouse_code: string;
    storage_location_code: string;
    rack_type: string;
    status: string;
    valid: boolean;
    errors: string[];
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
const previewSummary = ref<{ total_rows: number; valid_rows: number; error_rows: number } | null>(null);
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
        const { data } = await axios.post(routes.racksImportPreview, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        previewToken.value = data.token;
        previewSummary.value = data.summary;
        previewRows.value = data.preview_rows;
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
        const { data } = await axios.post(routes.racksImportConfirm, {
            token: previewToken.value,
        });
        showSuccessToast(`Imported ${data.imported} rack(s) successfully.`);
        resetState();
        emit('imported');
        emit('close');
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            showErrorToast(
                error.response?.data?.errors?.token?.[0] ??
                    error.response?.data?.message ??
                    'Import failed. Please try again.'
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
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            role="dialog"
            aria-modal="true"
            aria-label="Import racks"
            @click.self="handleClose"
        >
            <div class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Import Racks</h2>
                        <p class="text-xs text-slate-500">
                            Upload an XLSX or CSV file. Download a template to see supported columns.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                        aria-label="Close modal"
                        @click="handleClose"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="space-y-4 overflow-y-auto p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                        <div class="flex items-center gap-3">
                            <FileSpreadsheet class="h-8 w-8 text-blue-600" aria-hidden="true" />
                            <div>
                                <p class="text-sm font-medium text-slate-900">Download Import Template</p>
                                <p class="text-xs text-slate-500">
                                    Includes Warehouse Code, Storage Location Code, Rack Type, and Capacity fields.
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <a
                                :href="`${routes.racksImportTemplate}?format=xlsx`"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            >
                                <Download class="h-3.5 w-3.5" />
                                XLSX
                            </a>
                            <a
                                :href="`${routes.racksImportTemplate}?format=csv`"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            >
                                <Download class="h-3.5 w-3.5" />
                                CSV
                            </a>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <input
                            type="file"
                            accept=".xlsx,.csv,.txt"
                            aria-label="Select import file"
                            class="block flex-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100"
                            @change="onFileChange"
                        />
                        <button
                            type="button"
                            :disabled="!selectedFile || isPreviewing"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                            @click="handlePreview"
                        >
                            <Upload class="h-4 w-4" />
                            {{ isPreviewing ? 'Validating...' : 'Preview & Validate' }}
                        </button>
                    </div>

                    <p v-if="uploadError" class="rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700">
                        {{ uploadError }}
                    </p>

                    <div v-if="previewSummary" class="space-y-3">
                        <div class="grid grid-cols-3 gap-3 text-center">
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                                <p class="text-xs text-slate-500">Total Rows</p>
                                <p class="text-lg font-semibold text-slate-900">{{ previewSummary.total_rows }}</p>
                            </div>
                            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3">
                                <p class="text-xs text-emerald-700">Valid Rows</p>
                                <p class="text-lg font-semibold text-emerald-700">{{ previewSummary.valid_rows }}</p>
                            </div>
                            <div class="rounded-lg border border-rose-200 bg-rose-50 p-3">
                                <p class="text-xs text-rose-700">Error Rows</p>
                                <p class="text-lg font-semibold text-rose-700">{{ previewSummary.error_rows }}</p>
                            </div>
                        </div>

                        <div class="max-h-64 overflow-auto rounded-lg border border-slate-200">
                            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                                <thead class="bg-slate-50 text-slate-500 uppercase">
                                    <tr>
                                        <th class="px-3 py-2">Row</th>
                                        <th class="px-3 py-2">Code</th>
                                        <th class="px-3 py-2">Name</th>
                                        <th class="px-3 py-2">Warehouse / Loc</th>
                                        <th class="px-3 py-2">Validation</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="row in previewRows" :key="row.row_number">
                                        <td class="px-3 py-2 text-slate-500">{{ row.row_number }}</td>
                                        <td class="px-3 py-2 font-mono">{{ row.rack_code }}</td>
                                        <td class="px-3 py-2 font-medium text-slate-900">{{ row.rack_name }}</td>
                                        <td class="px-3 py-2 text-slate-600">
                                            {{ row.warehouse_code }} / {{ row.storage_location_code }}
                                        </td>
                                        <td class="px-3 py-2">
                                            <span
                                                v-if="row.valid"
                                                class="inline-flex items-center gap-1 text-emerald-700"
                                            >
                                                <CheckCircle2 class="h-3.5 w-3.5" /> Valid
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-start gap-1 text-rose-700"
                                            >
                                                <AlertCircle class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                                {{ row.errors.join(' ') }}
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-3.5">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="handleClose"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        :disabled="!previewToken || !previewSummary || previewSummary.valid_rows === 0 || isConfirming"
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
                        @click="handleConfirm"
                    >
                        {{ isConfirming ? 'Importing...' : `Import ${previewSummary?.valid_rows ?? 0} Valid Row(s)` }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
