<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Eye, EyeOff, X } from 'lucide-vue-next';
import { routes } from '@/lib/routes';
import type { RoleOption, UserRecord } from '@/types/users';

interface Props {
    open: boolean;
    user: UserRecord | null;
    assignableRoles: RoleOption[];
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const isEditMode = computed(() => props.user !== null);
const nameInputRef = ref<HTMLInputElement | null>(null);
const panelRef = ref<HTMLDivElement | null>(null);
const showPassword = ref(false);
const showPasswordConfirmation = ref(false);
let previousActiveElement: HTMLElement | null = null;
let previousBodyOverflow: string | null = null;

const defaultRole = computed(
    () =>
        props.assignableRoles.find((r) => r.value === 'operator')?.value ??
        props.assignableRoles[0]?.value ??
        'operator'
);

const form = useForm({
    name: '',
    email: '',
    role: 'operator',
    is_active: true,
    password: '',
    password_confirmation: '',
});

const isSystemAccount = computed(() => props.user?.is_system ?? false);

watch(
    () => [props.open, props.user] as const,
    async ([isOpen, targetUser], [wasOpen]) => {
        if (!isOpen) {
            showPassword.value = false;
            showPasswordConfirmation.value = false;
            if (wasOpen) {
                restoreBodyScroll();
                if (
                    previousActiveElement &&
                    typeof previousActiveElement.focus === 'function'
                ) {
                    previousActiveElement.focus();
                }
                previousActiveElement = null;
            }
            return;
        }

        if (!wasOpen) {
            previousActiveElement =
                document.activeElement instanceof HTMLElement
                    ? document.activeElement
                    : null;
            lockBodyScroll();
        }

        showPassword.value = false;
        showPasswordConfirmation.value = false;
        form.clearErrors();

        if (targetUser) {
            form.name = targetUser.name;
            form.email = targetUser.email;
            form.role = targetUser.role ?? defaultRole.value;
            form.is_active = targetUser.is_active;
            form.password = '';
            form.password_confirmation = '';
        } else {
            form.reset();
            form.role = defaultRole.value;
            form.is_active = true;
        }

        await nextTick();
        nameInputRef.value?.focus();
    }
);

function lockBodyScroll(): void {
    if (previousBodyOverflow === null) {
        previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
    }
}

function restoreBodyScroll(): void {
    if (previousBodyOverflow !== null) {
        document.body.style.overflow = previousBodyOverflow;
        previousBodyOverflow = null;
    }
}

function getFocusableElements(): HTMLElement[] {
    if (!panelRef.value) {
        return [];
    }

    const selector =
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

    return Array.from(panelRef.value.querySelectorAll<HTMLElement>(selector)).filter(
        (el) => el.offsetParent !== null || el === document.activeElement
    );
}

function handleClose(): void {
    if (form.processing) {
        return;
    }
    emit('close');
}

function handlePasswordConfirmationInput(): void {
    form.clearErrors('password_confirmation');
    if (form.password === form.password_confirmation) {
        form.clearErrors('password');
    }
}

function handleSubmit(): void {
    if (isEditMode.value && props.user) {
        form.transform((data) => ({
            name: data.name,
            email: data.email,
            role: data.role,
            is_active: data.is_active,
        })).put(`${routes.users}/${props.user.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                emit('close');
            },
        });
        return;
    }

    form.transform((data) => ({
        name: data.name,
        email: data.email,
        role: data.role,
        is_active: data.is_active,
        password: data.password,
        password_confirmation: data.password_confirmation,
    })).post(routes.users, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            emit('close');
        },
    });
}

function handleKeydown(event: KeyboardEvent): void {
    if (!props.open) {
        return;
    }

    if (event.key === 'Escape') {
        handleClose();
        return;
    }

    if (event.key === 'Tab') {
        const focusable = getFocusableElements();
        if (focusable.length === 0) {
            event.preventDefault();
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        const active = document.activeElement;

        if (event.shiftKey) {
            if (active === first || !panelRef.value?.contains(active)) {
                event.preventDefault();
                last.focus();
            }
        } else if (active === last || !panelRef.value?.contains(active)) {
            event.preventDefault();
            first.focus();
        }
    }
}

onMounted(() => {
    document.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown);
    restoreBodyScroll();
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="user-form-modal-title"
        >
            <!-- Backdrop -->
            <div
                class="fixed inset-0 bg-slate-900/50 backdrop-blur-[1px] transition-opacity"
                aria-hidden="true"
                @click="handleClose"
            />

            <!-- Modal Panel -->
            <div
                ref="panelRef"
                class="relative z-10 max-h-[calc(100vh-2rem)] w-full max-w-lg overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl"
            >
                <div
                    class="flex items-center justify-between border-b border-slate-200 px-6 py-4"
                >
                    <div>
                        <h2
                            id="user-form-modal-title"
                            class="text-lg font-bold text-slate-900"
                        >
                            {{ isEditMode ? 'Edit User' : 'Add New User' }}
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{
                                isEditMode
                                    ? 'Update user profile, role assignment, and account status.'
                                    : 'Create a new Desqoo Olympus user account.'
                            }}
                        </p>
                    </div>
                    <button
                        type="button"
                        :disabled="form.processing"
                        aria-label="Close modal"
                        class="rounded-lg p-1.5 text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 disabled:opacity-50"
                        @click="handleClose"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <form class="space-y-4 p-6" novalidate @submit.prevent="handleSubmit">
                    <!-- Name -->
                    <div>
                        <label
                            for="user-form-name"
                            class="block text-sm font-medium text-slate-700"
                        >
                            Full Name
                        </label>
                        <input
                            id="user-form-name"
                            ref="nameInputRef"
                            v-model="form.name"
                            type="text"
                            required
                            autocomplete="name"
                            placeholder="e.g. Rajesh Kumar"
                            :aria-invalid="Boolean(form.errors.name)"
                            :aria-describedby="
                                form.errors.name ? 'user-name-error' : undefined
                            "
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                            :class="
                                form.errors.name
                                    ? 'border-red-500 focus:border-red-600 focus:ring-red-600/20'
                                    : ''
                            "
                            @input="form.clearErrors('name')"
                        />
                        <p
                            v-if="form.errors.name"
                            id="user-name-error"
                            role="alert"
                            class="mt-1 text-xs font-medium text-red-600"
                        >
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <!-- Email -->
                    <div>
                        <label
                            for="user-form-email"
                            class="block text-sm font-medium text-slate-700"
                        >
                            Email Address
                        </label>
                        <input
                            id="user-form-email"
                            v-model="form.email"
                            type="email"
                            required
                            autocomplete="email"
                            placeholder="name@desqooolympus.local"
                            :aria-invalid="Boolean(form.errors.email)"
                            :aria-describedby="
                                form.errors.email ? 'user-email-error' : undefined
                            "
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                            :class="
                                form.errors.email
                                    ? 'border-red-500 focus:border-red-600 focus:ring-red-600/20'
                                    : ''
                            "
                            @input="form.clearErrors('email')"
                        />
                        <p
                            v-if="form.errors.email"
                            id="user-email-error"
                            role="alert"
                            class="mt-1 text-xs font-medium text-red-600"
                        >
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <!-- Role & Status -->
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label
                                for="user-form-role"
                                class="block text-sm font-medium text-slate-700"
                            >
                                Role
                            </label>
                            <select
                                id="user-form-role"
                                v-model="form.role"
                                required
                                :aria-invalid="Boolean(form.errors.role)"
                                :aria-describedby="
                                    form.errors.role ? 'user-role-error' : undefined
                                "
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                                :class="
                                    form.errors.role
                                        ? 'border-red-500 focus:border-red-600 focus:ring-red-600/20'
                                        : ''
                                "
                                @change="form.clearErrors('role')"
                            >
                                <option
                                    v-for="option in assignableRoles"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </option>
                            </select>
                            <p
                                v-if="form.errors.role"
                                id="user-role-error"
                                role="alert"
                                class="mt-1 text-xs font-medium text-red-600"
                            >
                                {{ form.errors.role }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="user-form-status"
                                class="block text-sm font-medium text-slate-700"
                            >
                                Account Status
                            </label>
                            <select
                                id="user-form-status"
                                v-model="form.is_active"
                                :disabled="isSystemAccount"
                                :aria-invalid="Boolean(form.errors.is_active)"
                                :aria-describedby="
                                    form.errors.is_active
                                        ? 'user-is_active-error'
                                        : undefined
                                "
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20 disabled:bg-slate-100 disabled:text-slate-500"
                                :class="
                                    form.errors.is_active
                                        ? 'border-red-500 focus:border-red-600 focus:ring-red-600/20'
                                        : ''
                                "
                                @change="form.clearErrors('is_active')"
                            >
                                <option :value="true">Active</option>
                                <option :value="false">Inactive</option>
                            </select>
                            <p
                                v-if="isSystemAccount"
                                class="mt-1 text-[11px] text-slate-500"
                            >
                                System accounts cannot be deactivated.
                            </p>
                            <p
                                v-if="form.errors.is_active"
                                id="user-is_active-error"
                                role="alert"
                                class="mt-1 text-xs font-medium text-red-600"
                            >
                                {{ form.errors.is_active }}
                            </p>
                        </div>
                    </div>

                    <!-- Password Fields (Create Mode Only) -->
                    <template v-if="!isEditMode">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label
                                    for="user-form-password"
                                    class="block text-sm font-medium text-slate-700"
                                >
                                    Password
                                </label>
                                <div class="relative mt-1">
                                    <input
                                        id="user-form-password"
                                        v-model="form.password"
                                        :type="showPassword ? 'text' : 'password'"
                                        required
                                        autocomplete="new-password"
                                        placeholder="Min 8 chars, mixed case & number"
                                        :aria-invalid="Boolean(form.errors.password)"
                                        :aria-describedby="
                                            form.errors.password
                                                ? 'user-password-error'
                                                : undefined
                                        "
                                        class="block w-full rounded-lg border border-slate-300 py-2 pl-3 pr-10 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                                        :class="
                                            form.errors.password
                                                ? 'border-red-500 focus:border-red-600 focus:ring-red-600/20'
                                                : ''
                                        "
                                        @input="form.clearErrors('password')"
                                    />
                                    <button
                                        type="button"
                                        :disabled="form.processing"
                                        :aria-label="
                                            showPassword
                                                ? 'Hide password'
                                                : 'Show password'
                                        "
                                        :aria-pressed="showPassword"
                                        class="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-r-lg text-slate-400 transition-colors hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 disabled:cursor-not-allowed disabled:opacity-50"
                                        @click="showPassword = !showPassword"
                                    >
                                        <Eye
                                            v-if="!showPassword"
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                        <EyeOff
                                            v-else
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </div>
                                <p
                                    v-if="form.errors.password"
                                    id="user-password-error"
                                    role="alert"
                                    class="mt-1 text-xs font-medium text-red-600"
                                >
                                    {{ form.errors.password }}
                                </p>
                            </div>

                            <div>
                                <label
                                    for="user-form-password-confirmation"
                                    class="block text-sm font-medium text-slate-700"
                                >
                                    Confirm Password
                                </label>
                                <div class="relative mt-1">
                                    <input
                                        id="user-form-password-confirmation"
                                        v-model="form.password_confirmation"
                                        :type="
                                            showPasswordConfirmation
                                                ? 'text'
                                                : 'password'
                                        "
                                        required
                                        autocomplete="new-password"
                                        placeholder="Re-enter password"
                                        :aria-invalid="
                                            Boolean(
                                                form.errors.password_confirmation
                                            )
                                        "
                                        :aria-describedby="
                                            form.errors.password_confirmation
                                                ? 'user-password_confirmation-error'
                                                : undefined
                                        "
                                        class="block w-full rounded-lg border border-slate-300 py-2 pl-3 pr-10 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                                        :class="
                                            form.errors.password_confirmation
                                                ? 'border-red-500 focus:border-red-600 focus:ring-red-600/20'
                                                : ''
                                        "
                                        @input="handlePasswordConfirmationInput"
                                    />
                                    <button
                                        type="button"
                                        :disabled="form.processing"
                                        :aria-label="
                                            showPasswordConfirmation
                                                ? 'Hide confirm password'
                                                : 'Show confirm password'
                                        "
                                        :aria-pressed="showPasswordConfirmation"
                                        class="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-r-lg text-slate-400 transition-colors hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 disabled:cursor-not-allowed disabled:opacity-50"
                                        @click="
                                            showPasswordConfirmation =
                                                !showPasswordConfirmation
                                        "
                                    >
                                        <Eye
                                            v-if="!showPasswordConfirmation"
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                        <EyeOff
                                            v-else
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </div>
                                <p
                                    v-if="form.errors.password_confirmation"
                                    id="user-password_confirmation-error"
                                    role="alert"
                                    class="mt-1 text-xs font-medium text-red-600"
                                >
                                    {{ form.errors.password_confirmation }}
                                </p>
                            </div>
                        </div>
                    </template>

                    <!-- Footer Actions -->
                    <div
                        class="flex items-center justify-end gap-2.5 border-t border-slate-200 pt-4"
                    >
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-xs transition-colors hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 disabled:opacity-50"
                            @click="handleClose"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center justify-center rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-blue-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {{
                                form.processing
                                    ? isEditMode
                                        ? 'Saving...'
                                        : 'Creating...'
                                    : isEditMode
                                      ? 'Save Changes'
                                      : 'Create User'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
