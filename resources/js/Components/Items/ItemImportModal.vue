<script setup lang="ts">
import { ref } from 'vue';
import {
    AlertTriangle,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Upload,
    X,
} from 'lucide-vue-next';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';

interface PreviewResponse {
    token: string;
    expires_at: string;
    total_rows: number;
    valid_count: number;
    invalid_count: number;
    preview_rows: Array<{
        row: number;
        item_code: string;
        item_name: string;
        category_code: string;
        item_type_code: string;
        stock_uom_code: string;
        status: string;
    }>;
    invalid_rows: Array<{
        row: number;
        item_code: string;
        item_name: string;
        errors: Array<{ column: string; message: string }>;
    }>;
    invalid_rows_truncated: boolean;
}

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'imported'): void;
}>();

const file = ref<File | null>(null);
const isUploading = ref(false);
const isConfirming = ref(false);
const preview = ref<PreviewResponse | null>(null);
const errorMessage = ref<string | null>(null);

function getCsrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    if (match) return decodeURIComponent(match[1]);
    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    file.value = input.files?.[0] ?? null;
    preview.value = null;
    errorMessage.value = null;
}

async function uploadPreview(): Promise<void> {
    if (!file.value) return;
    isUploading.value = true;
    errorMessage.value = null;

    const formData = new FormData();
    formData.append('file', file.value);

    try {
        const res = await fetch(routes.itemsImportPreview, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            body: formData,
        });

        const data = await res.json();
        if (!res.ok) {
            errorMessage.value =
                data?.errors?.file?.[0] ??
                data?.message ??
                'Failed to validate import file.';
            return;
        }

        preview.value = data as PreviewResponse;
    } catch {
        errorMessage.value = 'Network error while uploading import file.';
    } finally {
        isUploading.value = false;
    }
}

async function confirmImport(): Promise<void> {
    if (!preview.value || preview.value.valid_count === 0) return;
    isConfirming.value = true;
    errorMessage.value = null;

    try {
        const res = await fetch(routes.itemsImportConfirm, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({ token: preview.value.token }),
        });

        const data = await res.json();
        if (!res.ok) {
            const msg =
                data?.errors?.token?.[0] ??
                data?.message ??
                'Failed to confirm import.';
            errorMessage.value = msg;
            showErrorToast(msg);
            return;
        }

        showSuccessToast(
            data.message ?? `${data.imported_count} items imported successfully.`
        );
        resetAndClose(true);
    } catch {
        errorMessage.value = 'Network error while confirming import.';
    } finally {
        isConfirming.value = false;
    }
}

function resetAndClose(didImport = false): void {
    file.value = null;
    preview.value = null;
    errorMessage.value = null;
    if (didImport) {
        emit('imported');
    }
    emit('close');
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        aria-label="Import Items"
    >
        <div class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-xl bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                <div class="flex items-center gap-2.5">
                    <FileSpreadsheet class="h-5 w-5 text-blue-600" aria-hidden="true" />
                    <h2 class="text-base font-semibold text-slate-900">Import Items (CSV / Excel)</h2>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                    @click="resetAndClose(false)"
                >
                    <X class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div class="flex-1 space-y-5 overflow-y-auto p-6">
                <!-- Template Download -->
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <div>
                        <p class="text-sm font-medium text-slate-900">Download Import Template</p>
                        <p class="text-xs text-slate-500">
                            Leave Item Code blank to auto-generate based on Item Type.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a
                            :href="`${routes.itemsImportTemplate}?format=xlsx`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            XLSX Template
                        </a>
                        <a
                            :href="`${routes.itemsImportTemplate}?format=csv`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            CSV Template
                        </a>
                    </div>
                </div>

                <!-- File Upload -->
                <div>
                    <label class="block text-sm font-medium text-slate-700">Upload File (.xlsx or .csv)</label>
                    <div class="mt-2 flex items-center gap-3">
                        <input
                            type="file"
                            accept=".csv,.txt,.xlsx"
                            class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100"
                            @change="onFileChange"
                        />
                        <button
                            type="button"
                            :disabled="!file || isUploading"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-medium text-white hover:bg-blue-700 disabled:opacity-50"
                            @click="uploadPreview"
                        >
                            <Upload class="h-4 w-4" aria-hidden="true" />
                            {{ isUploading ? 'Validating...' : 'Validate & Preview' }}
                        </button>
                    </div>
                </div>

                <!-- Error -->
                <div v-if="errorMessage" class="rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">
                    {{ errorMessage }}
                </div>

                <!-- Preview Summary -->
                <div v-if="preview" class="space-y-4">
                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-center">
                            <p class="text-xs text-slate-500">Total Rows</p>
                            <p class="mt-1 text-lg font-bold text-slate-900">{{ preview.total_rows }}</p>
                        </div>
                        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-center">
                            <p class="text-xs text-emerald-700">Valid Rows</p>
                            <p class="mt-1 text-lg font-bold text-emerald-700">{{ preview.valid_count }}</p>
                        </div>
                        <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-center">
                            <p class="text-xs text-red-700">Invalid Rows</p>
                            <p class="mt-1 text-lg font-bold text-red-700">{{ preview.invalid_count }}</p>
                        </div>
                    </div>

                    <!-- Invalid Rows -->
                    <div v-if="preview.invalid_rows.length > 0" class="rounded-lg border border-red-200 bg-red-50/50 p-3">
                        <div class="mb-2 flex items-center gap-1.5 text-xs font-semibold text-red-800">
                            <AlertTriangle class="h-4 w-4" aria-hidden="true" />
                            Invalid Rows (will not be imported)
                        </div>
                        <div class="max-h-48 space-y-2 overflow-y-auto text-xs">
                            <div
                                v-for="errRow in preview.invalid_rows"
                                :key="errRow.row"
                                class="rounded border border-red-200 bg-white p-2"
                            >
                                <p class="font-semibold text-slate-800">
                                    Row {{ errRow.row }}: {{ errRow.item_name }} ({{ errRow.item_code }})
                                </p>
                                <ul class="mt-1 list-disc pl-4 text-red-700">
                                    <li v-for="(e, idx) in errRow.errors" :key="idx">
                                        <strong>{{ e.column }}:</strong> {{ e.message }}
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <!-- Valid Rows Preview -->
                    <div v-if="preview.preview_rows.length > 0" class="rounded-lg border border-emerald-200 bg-emerald-50/30 p-3">
                        <div class="mb-2 flex items-center gap-1.5 text-xs font-semibold text-emerald-800">
                            <CheckCircle2 class="h-4 w-4" aria-hidden="true" />
                            Valid Rows Preview (first {{ preview.preview_rows.length }})
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-left text-xs">
                                <thead class="border-b border-slate-200 text-slate-600">
                                    <tr>
                                        <th class="px-2 py-1.5">Row</th>
                                        <th class="px-2 py-1.5">Code</th>
                                        <th class="px-2 py-1.5">Name</th>
                                        <th class="px-2 py-1.5">Category</th>
                                        <th class="px-2 py-1.5">Type</th>
                                        <th class="px-2 py-1.5">UOM</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="r in preview.preview_rows" :key="r.row">
                                        <td class="px-2 py-1.5">{{ r.row }}</td>
                                        <td class="px-2 py-1.5 font-mono">{{ r.item_code }}</td>
                                        <td class="px-2 py-1.5 font-medium">{{ r.item_name }}</td>
                                        <td class="px-2 py-1.5">{{ r.category_code }}</td>
                                        <td class="px-2 py-1.5">{{ r.item_type_code }}</td>
                                        <td class="px-2 py-1.5">{{ r.stock_uom_code }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-3">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    @click="resetAndClose(false)"
                >
                    Close
                </button>
                <button
                    v-if="preview && preview.valid_count > 0"
                    type="button"
                    :disabled="isConfirming"
                    class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                    @click="confirmImport"
                >
                    {{ isConfirming ? 'Importing...' : `Import ${preview.valid_count} Valid Items` }}
                </button>
            </div>
        </div>
    </div>
</template>
