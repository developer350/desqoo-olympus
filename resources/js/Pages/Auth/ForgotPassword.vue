<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import PrimaryButton from '@/Components/Auth/PrimaryButton.vue';
import StatusBanner from '@/Components/Auth/StatusBanner.vue';
import TextInput from '@/Components/Auth/TextInput.vue';
import { routes } from '@/lib/routes';

interface Props {
    status?: string | null;
}

defineProps<Props>();

const form = useForm({
    email: '',
});

function submit(): void {
    form.post(routes.passwordEmail);
}
</script>

<template>
    <Head title="Forgot Password" />

    <AuthLayout
        title="Forgot Password"
        subtitle="Enter your account email address and we will send a password reset link."
    >
        <StatusBanner
            v-if="status"
            variant="info"
            :message="status"
            class="mb-5"
        />

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <TextInput
                id="email"
                v-model="form.email"
                label="Email Address"
                type="email"
                autocomplete="email"
                placeholder="operator@desqooolympus.local"
                required
                autofocus
                :error="form.errors.email"
                @update:model-value="form.clearErrors('email')"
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

            <PrimaryButton :loading="form.processing">
                Send Password Reset Link
            </PrimaryButton>
        </form>

        <div class="mt-5 text-center">
            <Link
                :href="routes.login"
                class="inline-flex min-h-[44px] items-center rounded px-2 text-sm font-medium text-sky-400 hover:text-sky-300 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 focus-visible:ring-offset-2 focus-visible:ring-offset-[#050811]"
            >
                Back to Sign In
            </Link>
        </div>
    </AuthLayout>
</template>
