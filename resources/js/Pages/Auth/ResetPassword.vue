<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import PasswordInput from '@/Components/Auth/PasswordInput.vue';
import PrimaryButton from '@/Components/Auth/PrimaryButton.vue';
import TextInput from '@/Components/Auth/TextInput.vue';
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
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <TextInput
                id="email"
                v-model="form.email"
                label="Email Address"
                type="email"
                autocomplete="email"
                required
                :error="form.errors.email"
            >
                <template #icon>
                    <svg
                        class="h-4 w-4"
                        viewBox="0 0 20 20"
                        fill="currentColor"
                        aria-hidden="true"
                    >
                        <path
                            d="M3 4a2 2 0 00-2 2v1.161l8.441 4.221a1.25 1.25 0 001.118 0L19 7.162V6a2 2 0 00-2-2H3z"
                        />
                        <path
                            d="M19 8.839l-7.77 3.885a2.75 2.75 0 01-2.46 0L1 8.839V14a2 2 0 002 2h14a2 2 0 002-2V8.839z"
                        />
                    </svg>
                </template>
            </TextInput>

            <PasswordInput
                id="password"
                v-model="form.password"
                label="New Password"
                autocomplete="new-password"
                placeholder="Minimum 8 characters"
                required
                :error="form.errors.password"
            />

            <PasswordInput
                id="password_confirmation"
                v-model="form.password_confirmation"
                label="Confirm Password"
                autocomplete="new-password"
                placeholder="Re-enter new password"
                required
                :error="form.errors.password_confirmation"
            />

            <div class="pt-2">
                <PrimaryButton :loading="form.processing">
                    Reset Password
                </PrimaryButton>
            </div>
        </form>
    </AuthLayout>
</template>
