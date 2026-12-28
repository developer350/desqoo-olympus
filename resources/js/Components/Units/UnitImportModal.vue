<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue';
import axios from 'axios';
import { AlertCircle, CheckCircle2, Download, Upload, X } from 'lucide-vue-next';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { UnitImportPreviewResponse } from '@/types/units';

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
const preview = ref<UnitImportPreviewResponse | null>(null);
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
        const response = await axios.post<UnitImportPreviewResponse>(
            routes.unitsImportPreview,
            formData,
            { headers: { 'Content-Type': 'multipart/form-data' } }
        );
        preview.value = response.data;
    } catch (err: unknown) {
        if (axios.isAxiosError(err)) {
            const msg = err.response?.data?.errors?.file?.[0] ?? err.response?.data?.message ?? 'Failed to parse import file.';
            errorMessage.value = String(msg);
        } else {
            errorMessage.value = 'Failed to parse import file.';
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
        const response = await axios.post<{ message: string }>(
            routes.unitsImportConfirm,
            { import_token: preview.value.import_token }
        );
        showSuccessToast(response.data.message);
        preview.value = null;
        selectedFile.value = null;
        emit('imported');
        emit('close');
    } catch (err: unknown) {
        if (axios.isAxiosError(err)) {
            const msg = err.response?.data?.errors?.import_token?.[0] ?? err.response?.data?.message ?? 'Import failed.';
            errorMessage.value = String(msg);
            showErrorToast(errorMessage.value);
        }
    } finally {
        isConfirming.value = false;
    }
}

function closeModal(): void {
    preview.value = null;
    selectedFile.value = null;
    errorMessage.value = null;
    emit('close');
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            @click.self="closeModal"
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="unit-import-title"
                class="flex max-h-[90vh] w-full max-w-4xl flex-col rounded-xl bg-white shadow-2xl"
            >
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <div>
                        <h2 id="unit-import-title" class="text-lg font-bold text-slate-900">
                            Import Units of Measurement
                        </h2>
                        <p class="text-xs text-slate-500">
                            Upload an XLSX or CSV file. Base units are automatically created before derived units.
                        </p>
                    </div>
                    <button
                        ref="closeButtonRef"
                        type="button"
                        aria-label="Close modal"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                        @click="closeModal"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-6">
                    <!-- Template Download -->
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                        <span class="text-xs font-medium text-slate-700">
                            Need a template with the exact column headers?
                        </span>
                        <div class="flex items-center gap-2">
                            <a
                                :href="`${routes.unitsImportTemplate}?format=xlsx`"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                <Download class="h-3.5 w-3.5" aria-hidden="true" />
                                XLSX Template
                            </a>
                            <a
                                :href="`${routes.unitsImportTemplate}?format=csv`"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                <Download class="h-3.5 w-3.5" aria-hidden="true" />
                                CSV Template
                            </a>
                        </div>
                    </div>

                    <!-- File Upload -->
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <input
                            type="file"
                            accept=".xlsx,.csv"
                            aria-label="Select XLSX or CSV file to import"
                            class="block w-full text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100"
                            @change="handleFileChange"
                        />
                        <button
                            type="button"
                            :disabled="!selectedFile || isUploading"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                            @click="uploadAndPreview"
                        >
                            <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                            {{ isUploading ? 'Validating...' : 'Preview Import' }}
                        </button>
                    </div>

                    <div
                        v-if="errorMessage"
                        class="flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700"
                    >
                        <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>{{ errorMessage }}</span>
                    </div>

                    <!-- Preview Table -->
                    <div v-if="preview" class="space-y-3">
                        <div class="flex flex-wrap items-center gap-3 text-xs">
                            <span class="rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-700">
                                Total: {{ preview.total_rows }}
                            </span>
                            <span class="rounded-full bg-emerald-50 px-3 py-1 font-semibold text-emerald-700">
                                Valid: {{ preview.valid_count }}
                            </span>
                            <span
                                v-if="preview.invalid_count > 0"
                                class="rounded-full bg-rose-50 px-3 py-1 font-semibold text-rose-700"
                            >
                                Invalid: {{ preview.invalid_count }}
                            </span>
                        </div>

                        <div class="max-h-72 overflow-auto rounded-lg border border-slate-200">
                            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                                <thead class="bg-slate-50 font-semibold text-slate-600">
                                    <tr>
                                        <th class="px-3 py-2">Row</th>
                                        <th class="px-3 py-2">Name</th>
                                        <th class="px-3 py-2">Symbol</th>
                                        <th class="px-3 py-2">Validation</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <tr
                                        v-for="row in preview.rows"
                                        :key="row.row_number"
                                        :class="row.valid ? 'bg-white' : 'bg-rose-50/40'"
                                    >
                                        <td class="px-3 py-2 font-mono text-slate-500">{{ row.row_number }}</td>
                                        <td class="px-3 py-2 font-semibold text-slate-900">{{ row.data.unit_name || '—' }}</td>
                                        <td class="px-3 py-2 font-mono text-slate-700">{{ row.data.unit_symbol || '—' }}</td>
                                        <td class="px-3 py-2">
                                            <span
                                                v-if="row.valid"
                                                class="inline-flex items-center gap-1 font-semibold text-emerald-700"
                                            >
                                                <CheckCircle2 class="h-3.5 w-3.5" aria-hidden="true" />
                                                Ready
                                            </span>
                                            <ul v-else class="list-disc pl-4 text-rose-700">
                                                <li v-for="(err, idx) in row.errors" :key="idx">{{ err }}</li>
                                            </ul>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-3.5">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        @click="closeModal"
                    >
                        Cancel
                    </button>
                    <button
                        v-if="preview && preview.valid_count > 0"
                        type="button"
                        :disabled="isConfirming"
                        class="rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                        @click="confirmImport"
                    >
                        {{ isConfirming ? 'Importing...' : `Import ${preview.valid_count} Valid Row(s)` }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
