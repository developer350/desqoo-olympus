import Swal, { type SweetAlertIcon } from 'sweetalert2';

export interface ConfirmActionOptions {
    title: string;
    text: string;
    confirmButtonText?: string;
    cancelButtonText?: string;
    icon?: SweetAlertIcon;
    tone?: 'danger' | 'warning' | 'primary';
}

const toneConfirmButtonClasses: Record<'danger' | 'warning' | 'primary', string> = {
    danger: 'inline-flex items-center justify-center rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600 focus-visible:ring-offset-1',
    warning: 'inline-flex items-center justify-center rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-amber-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 focus-visible:ring-offset-1',
    primary: 'inline-flex items-center justify-center rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-blue-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1',
};

export async function confirmAction({
    title,
    text,
    confirmButtonText = 'Confirm',
    cancelButtonText = 'Cancel',
    icon = 'warning',
    tone = 'primary',
}: ConfirmActionOptions): Promise<boolean> {
    const result = await Swal.fire({
        titleText: title,
        text,
        icon,
        showCancelButton: true,
        confirmButtonText,
        cancelButtonText,
        reverseButtons: true,
        buttonsStyling: false,
        customClass: {
            popup: 'rounded-xl border border-slate-200 bg-white p-6 shadow-xl text-slate-900',
            title: 'text-lg font-bold text-slate-900',
            htmlContainer: 'text-sm text-slate-600 mt-1',
            actions: 'mt-5 flex items-center justify-end gap-2.5',
            confirmButton: toneConfirmButtonClasses[tone],
            cancelButton:
                'inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-xs transition-colors hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 focus-visible:ring-offset-1',
        },
    });

    return result.isConfirmed;
}

const Toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3500,
    timerProgressBar: true,
    customClass: {
        popup: 'rounded-xl border border-slate-200 bg-white text-slate-900 shadow-lg',
        title: 'text-sm font-semibold text-slate-900',
    },
});

export function showSuccessToast(message: string): void {
    void Toast.fire({
        icon: 'success',
        titleText: message,
    });
}

export function showErrorToast(message: string): void {
    void Toast.fire({
        icon: 'error',
        titleText: message,
    });
}

export function showWarningToast(message: string): void {
    void Toast.fire({
        icon: 'warning',
        titleText: message,
    });
}
