<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { usePermissions } from '../composables/usePermissions'
import NotificationBell from '../components/NotificationBell.vue'

const router = useRouter()
const authStore = useAuthStore()
const { hasRole, isPlatformAdmin, roleNames } = usePermissions()

const isSidebarOpen = ref(true)

const menuItems = [
  { label: 'Dashboard', path: '/dashboard', roles: ['Admin', 'Manager'] },
  { label: 'Orders', path: '/orders' },
  { label: 'Customers', path: '/customers' },
  { label: 'Products', path: '/products' },
  { label: 'Inventory', path: '/inventory', roles: ['Admin', 'Manager'] },
  { label: 'Users', path: '/users', roles: ['Admin', 'Manager'] },
  { label: 'Reports', path: '/reports', roles: ['Admin', 'Manager'] },
  { label: 'Audit Logs', path: '/audit-logs', roles: ['Admin'] },
]

const visibleMenuItems = computed(() => {
  if (isPlatformAdmin.value) {
    return [{ label: 'Platform Organizations', path: '/platform/organizations' }]
  }

  return menuItems.filter((item) => !item.roles || hasRole(item.roles))
})

const userInitials = computed(() => {
  const name = authStore.user?.name || 'U'
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('')
})

const roleLabel = computed(() => {
  if (isPlatformAdmin.value) return 'Platform Admin'
  return roleNames.value[0] || 'Organization User'
})

async function handleLogout() {
  try {
    await authStore.logout()
  } catch (error) {
    console.error('Logout failed:', error)
  } finally {
    authStore.clearAuth()
    router.push('/login')
  }
}
</script>

<template>
  <div class="min-h-screen bg-slate-50">
    <aside
      :class="[
        'fixed inset-y-0 left-0 z-30 w-64 bg-slate-900 text-white transition-transform',
        isSidebarOpen ? 'translate-x-0' : '-translate-x-full',
      ]"
    >
      <div class="flex h-16 items-center border-b border-slate-700 px-6">
        <h1 class="text-xl font-bold tracking-wide">OMS</h1>
        <span class="ml-2 text-xs text-slate-400">Management</span>
      </div>

      <nav class="space-y-1 p-4">
        <p class="mb-3 px-3 text-xs font-semibold uppercase tracking-wider text-slate-500">
          Main Menu
        </p>

        <RouterLink
          v-for="item in visibleMenuItems"
          :key="item.path"
          :to="item.path"
          class="block rounded-lg px-4 py-3 text-sm text-slate-300 transition hover:bg-slate-800 hover:text-white"
          active-class="!bg-blue-600 !text-white"
        >
          {{ item.label }}
        </RouterLink>
      </nav>

      <div class="absolute bottom-0 w-full border-t border-slate-700 p-4">
        <p class="text-sm font-medium">{{ authStore.user?.name || 'OMS User' }}</p>
        <p class="mt-1 text-xs text-slate-400">{{ roleLabel }}</p>
      </div>
    </aside>

    <div :class="isSidebarOpen ? 'md:ml-64' : ''">
      <header class="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-slate-200 bg-white px-6">
        <div class="flex items-center gap-4">
          <button
            type="button"
            class="rounded-lg p-2 text-slate-600 hover:bg-slate-100"
            aria-label="Toggle sidebar"
            @click="isSidebarOpen = !isSidebarOpen"
          >
            ☰
          </button>

          <span class="font-semibold text-slate-700">
            Order Management System
          </span>
        </div>

        <div class="flex items-center gap-3">
          <NotificationBell v-if="!isPlatformAdmin" />

          <span class="hidden text-sm text-slate-500 sm:block">
            Welcome, {{ authStore.user?.name || 'User' }}
          </span>

          <button
            type="button"
            class="rounded-lg px-3 py-2 text-sm font-medium text-red-600 hover:bg-red-50"
            @click="handleLogout"
          >
            Logout
          </button>

          <div class="flex h-9 w-9 items-center justify-center rounded-full bg-blue-100 text-xs font-semibold text-blue-700">
            {{ userInitials }}
          </div>
        </div>
      </header>

      <main class="p-6">
        <RouterView />
      </main>
    </div>
  </div>
</template>
