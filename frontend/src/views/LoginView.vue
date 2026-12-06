<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const router = useRouter()
const authStore = useAuthStore()

const email = ref('')
const password = ref('')
const loading = ref(false)
const errorMessage = ref('')


async function handleLogin() {
  errorMessage.value = ''
  loading.value = true

  try {
    await authStore.login({
      email: email.value,
      password: password.value,
    })

    router.push(
  authStore.user?.is_platform_admin
    ? '/platform/organizations'
    : '/dashboard'
)
  } catch (error) {
    const status = error.response?.status

    if (status === 422) {
      errorMessage.value =
        error.response?.data?.errors?.email?.[0] ||
        error.response?.data?.message ||
        'Please check your email and password.'
    } else if (status === 403) {
      errorMessage.value =
        error.response?.data?.message ||
        'Your account does not have access.'
    } else if (!error.response) {
      errorMessage.value =
        'Unable to connect to the server. Please try again.'
    } else {
      errorMessage.value = 'Something went wrong. Please try again.'
    }
  } finally {
    loading.value = false
  }
}

</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-slate-100 px-4">
    <div class="w-full max-w-md rounded-2xl bg-white p-8 shadow-lg">
      <div class="mb-8 text-center">
        <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-xl bg-blue-600 text-2xl font-bold text-white">
          O
        </div>

        <h1 class="text-2xl font-bold text-slate-900">
          Welcome to OMS
        </h1>

        <p class="mt-2 text-sm text-slate-500">
          Sign in to manage your operations
        </p>
      </div>

      <form class="space-y-5" @submit.prevent="handleLogin">
        <div>
          <label class="mb-2 block text-sm font-medium text-slate-700">
            Email address
          </label>

          <input
            v-model="email"
            type="email"
            required
            autocomplete="username"
            placeholder="admin@example.com"
            class="w-full rounded-lg border border-slate-300 px-4 py-3 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
          />
        </div>

        <div>
          <label class="mb-2 block text-sm font-medium text-slate-700">
            Password
          </label>

          <input
            v-model="password"
            type="password"
            required
            autocomplete="current-password"
            placeholder="Enter your password"
            class="w-full rounded-lg border border-slate-300 px-4 py-3 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
          />
        </div>

        <div
          v-if="errorMessage"
          class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
        >
          {{ errorMessage }}
        </div>

        <button
          type="submit"
          :disabled="loading"
          class="w-full rounded-lg bg-blue-600 py-3 font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-60"
        >
          {{ loading ? 'Signing in...' : 'Sign in' }}
        </button>
      </form>

      <p class="mt-8 text-center text-xs text-slate-400">
        Order Management System
      </p>
    </div>
  </div>
</template>
