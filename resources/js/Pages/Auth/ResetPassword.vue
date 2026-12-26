<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import PasswordInput from '@/Components/Auth/PasswordInput.vue';
import PrimaryButton from '@/Components/Auth/PrimaryButton.vue';
import StatusBanner from '@/Components/Auth/StatusBanner.vue';
import { routes } from '@/lib/routes';

interface Props {
    token: string;
    email: string;
}

const props = defineProps<Props>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

function handlePasswordConfirmationInput(): void {
    form.clearErrors('password_confirmation');
    if (form.password === form.password_confirmation) {
        form.clearErrors('password');
    }
}

function submit(): void {
    form.post(routes.passwordUpdate, {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
}
</script>

<template>
    <Head title="Reset Password" />

    <AuthLayout
        title="Reset Password"
        subtitle="Choose a new password for your Desqoo Olympus account."
    >
        <StatusBanner
            v-if="form.errors.email || form.errors.token"
            variant="error"
            :message="form.errors.email || form.errors.token || ''"
            class="mb-5"
        />

        <form class="space-y-4" novalidate @submit.prevent="submit">
            <PasswordInput
                id="password"
                v-model="form.password"
                label="New Password"
                autocomplete="new-password"
                placeholder="Minimum 8 characters"
                required
                :error="form.errors.password"
                @update:model-value="form.clearErrors('password')"
            />

            <PasswordInput
                id="password_confirmation"
                v-model="form.password_confirmation"
                label="Confirm Password"
                autocomplete="new-password"
                placeholder="Re-enter new password"
                required
                :error="form.errors.password_confirmation"
                @update:model-value="handlePasswordConfirmationInput"
            />

            <div class="pt-2">
                <PrimaryButton :loading="form.processing">
                    Reset Password
                </PrimaryButton>
            </div>
        </form>
    </AuthLayout>
</template>
