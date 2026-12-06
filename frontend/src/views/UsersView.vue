<script setup>
import { ref, computed, onMounted } from 'vue'
import { useAuthStore } from '../stores/auth'
import api from '../services/api'

const authStore = useAuthStore()

const users = ref([])
const loading = ref(false)
const saving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const showForm = ref(false)
const editingUser = ref(null)
const userToToggle = ref(null)

const currentPage = ref(1)
const lastPage = ref(1)
const totalUsers = ref(0)

const currentRoles = computed(() => {
  const roles = authStore.user?.roles ?? []

  return roles.map(role =>
    typeof role === 'string' ? role : role.name,
  )
})

const isAdmin = computed(() => currentRoles.value.includes('Admin'))
const isManager = computed(() => currentRoles.value.includes('Manager'))

const availableRoles = computed(() =>
  isAdmin.value ? ['Admin', 'Manager', 'Staff'] : ['Manager', 'Staff'],
)

const emptyForm = () => ({
  name: '',
  email: '',
  password: '',
  role: 'Staff',
})

const form = ref(emptyForm())

async function loadUsers(page = currentPage.value) {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get('/organization/users', {
      params: { page },
    })

    const paginator = response.data.data

    users.value = paginator.data ?? []
    currentPage.value = paginator.current_page
    lastPage.value = paginator.last_page
    totalUsers.value = paginator.total
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load users.'
  } finally {
    loading.value = false
  }
}

function userRoles(user) {
  return (user.roles ?? []).map(role =>
    typeof role === 'string' ? role : role.name,
  )
}

function canManageUser(user) {
  const roles = userRoles(user)

  if (user.id === authStore.user?.id) return false

  if (isAdmin.value) return true

  if (isManager.value) {
    return roles.includes('Staff')
  }

  return false
}

function openCreateForm() {
  editingUser.value = null
  form.value = emptyForm()
  errorMessage.value = ''
  showForm.value = true
}

function openEditForm(user) {
  editingUser.value = user

  form.value = {
    name: user.name ?? '',
    email: user.email ?? '',
    password: '',
    role: userRoles(user)[0] ?? 'Staff',
  }

  errorMessage.value = ''
  showForm.value = true
}

async function saveUser() {
  errorMessage.value = ''

  if (!form.value.name.trim() || !form.value.email.trim()) {
    errorMessage.value = 'Name and email are required.'
    return
  }

  if (!editingUser.value && form.value.password.length < 8) {
    errorMessage.value = 'Password must contain at least 8 characters.'
    return
  }

  saving.value = true

  try {
    if (editingUser.value) {
      await api.put(`/organization/users/${editingUser.value.id}`, {
        name: form.value.name.trim(),
        email: form.value.email.trim(),
        role: form.value.role,
      })

      successMessage.value = 'User updated successfully.'
    } else {
      await api.post('/organization/users', {
        name: form.value.name.trim(),
        email: form.value.email.trim(),
        password: form.value.password,
        role: form.value.role,
      })

      successMessage.value = 'User created successfully.'
      currentPage.value = 1
    }

    closeForm()
    await loadUsers(currentPage.value)
  } catch (error) {
    const errors = error.response?.data?.errors

    errorMessage.value = errors
      ? Object.values(errors).flat().join(' ')
      : error.response?.data?.message || 'Unable to save user.'
  } finally {
    saving.value = false
  }
}

function requestStatusChange(user) {
  userToToggle.value = user
  errorMessage.value = ''
}

async function updateUserStatus() {
  if (!userToToggle.value) return

  const user = userToToggle.value
  errorMessage.value = ''

  try {
    await api.patch(`/organization/users/${user.id}/status`, {
      is_active: !user.is_active,
    })

    successMessage.value = user.is_active
      ? 'User deactivated successfully.'
      : 'User activated successfully.'

    userToToggle.value = null
    await loadUsers(currentPage.value)
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to update user status.'
    userToToggle.value = null
  }
}

function changePage(page) {
  if (page >= 1 && page <= lastPage.value) {
    loadUsers(page)
  }
}

function closeForm() {
  showForm.value = false
  editingUser.value = null
  form.value = emptyForm()
}

function formatDate(date) {
  if (!date) return '—'

  return new Date(date).toLocaleDateString('en-IN', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  })
}

onMounted(async () => {
  if (!authStore.user) {
    try {
      await authStore.fetchUser()
    } catch {
      // The API request will show an appropriate error if access is denied.
    }
  }

  await loadUsers()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">User Management</h1>
        <p class="mt-1 text-sm text-gray-500">
          Manage organization members, roles, and account access.
        </p>
      </div>

      <button
        v-if="isAdmin || isManager"
        type="button"
        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
        @click="openCreateForm"
      >
        + Add User
      </button>
    </div>

    <div
      v-if="errorMessage"
      class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
    >
      {{ errorMessage }}
    </div>

    <div
      v-if="successMessage"
      class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700"
    >
      {{ successMessage }}
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
      <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
        <div>
          <h2 class="font-semibold text-gray-900">Organization Users</h2>
          <p class="text-sm text-gray-500">{{ totalUsers }} user(s)</p>
        </div>

        <button
          type="button"
          class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
          @click="loadUsers(currentPage)"
        >
          Refresh
        </button>
      </div>

      <div v-if="loading" class="p-8 text-center text-sm text-gray-500">
        Loading users...
      </div>

      <div v-else-if="!users.length" class="p-8 text-center text-sm text-gray-500">
        No users found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
          <thead class="bg-gray-50">
            <tr>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">
                User
              </th>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">
                Role
              </th>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">
                Status
              </th>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">
                Joined
              </th>
              <th class="px-5 py-3 text-right text-xs font-semibold uppercase text-gray-500">
                Actions
              </th>
            </tr>
          </thead>

          <tbody class="divide-y divide-gray-100">
            <tr v-for="user in users" :key="user.id">
              <td class="px-5 py-4">
                <p class="text-sm font-medium text-gray-900">{{ user.name }}</p>
                <p class="text-xs text-gray-500">{{ user.email }}</p>
                <span
                  v-if="user.id === authStore.user?.id"
                  class="mt-1 inline-block text-xs text-indigo-600"
                >
                  You
                </span>
              </td>

              <td class="px-5 py-4">
                <div class="flex flex-wrap gap-1">
                  <span
                    v-for="role in userRoles(user)"
                    :key="role"
                    class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-700"
                  >
                    {{ role }}
                  </span>
                  <span v-if="!userRoles(user).length" class="text-sm text-gray-400">
                    —
                  </span>
                </div>
              </td>

              <td class="px-5 py-4">
                <span
                  class="rounded-full px-2.5 py-1 text-xs font-medium"
                  :class="user.is_active
                    ? 'bg-green-100 text-green-700'
                    : 'bg-red-100 text-red-700'"
                >
                  {{ user.is_active ? 'Active' : 'Inactive' }}
                </span>
              </td>

              <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-500">
                {{ formatDate(user.created_at) }}
              </td>

              <td class="whitespace-nowrap px-5 py-4 text-right">
                <template v-if="canManageUser(user)">
                  <button
                    type="button"
                    class="mr-3 text-sm font-medium text-indigo-600 hover:text-indigo-800"
                    @click="openEditForm(user)"
                  >
                    Edit
                  </button>

                  <button
                    type="button"
                    class="text-sm font-medium"
                    :class="user.is_active
                      ? 'text-red-600 hover:text-red-800'
                      : 'text-green-600 hover:text-green-800'"
                    @click="requestStatusChange(user)"
                  >
                    {{ user.is_active ? 'Deactivate' : 'Activate' }}
                  </button>
                </template>

                <span v-else class="text-xs text-gray-400">No actions</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div
        v-if="lastPage > 1"
        class="flex items-center justify-between border-t border-gray-200 px-5 py-4"
      >
        <p class="text-sm text-gray-500">
          Page {{ currentPage }} of {{ lastPage }}
        </p>

        <div class="flex gap-2">
          <button
            type="button"
            :disabled="currentPage <= 1"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm disabled:opacity-40"
            @click="changePage(currentPage - 1)"
          >
            Previous
          </button>

          <button
            type="button"
            :disabled="currentPage >= lastPage"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm disabled:opacity-40"
            @click="changePage(currentPage + 1)"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <!-- Create/Edit User Modal -->
    <div
      v-if="showForm"
      class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/40 p-4"
      @click.self="closeForm"
    >
      <div class="my-8 w-full max-w-lg rounded-xl bg-white p-6 shadow-xl">
        <div class="mb-5 flex items-center justify-between">
          <h2 class="text-lg font-semibold text-gray-900">
            {{ editingUser ? 'Edit User' : 'Add User' }}
          </h2>
          <button
            type="button"
            class="text-2xl leading-none text-gray-400 hover:text-gray-700"
            @click="closeForm"
          >
            &times;
          </button>
        </div>

        <form class="space-y-4" @submit.prevent="saveUser">
          <div>
            <label class="mb-1 block text-sm font-medium text-gray-700">Full Name</label>
            <input
              v-model="form.name"
              type="text"
              maxlength="255"
              required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500"
            />
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-gray-700">Email</label>
            <input
              v-model="form.email"
              type="email"
              maxlength="255"
              required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500"
            />
          </div>

          <div v-if="!editingUser">
            <label class="mb-1 block text-sm font-medium text-gray-700">Password</label>
            <input
              v-model="form.password"
              type="password"
              minlength="8"
              required
              autocomplete="new-password"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500"
            />
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-gray-700">Role</label>
            <select
              v-model="form.role"
              required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500"
            >
              <option v-for="role in availableRoles" :key="role" :value="role">
                {{ role }}
              </option>
            </select>
          </div>

          <p class="text-xs text-gray-500">
            {{ editingUser
              ? 'Update the user details and assigned role.'
              : 'A new account will be created as active.' }}
          </p>

          <div class="flex justify-end gap-3 pt-2">
            <button
              type="button"
              class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700"
              @click="closeForm"
            >
              Cancel
            </button>

            <button
              type="submit"
              :disabled="saving"
              class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
            >
              {{ saving ? 'Saving...' : editingUser ? 'Save Changes' : 'Create User' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Activate/Deactivate Confirmation -->
    <div
      v-if="userToToggle"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
      @click.self="userToToggle = null"
    >
      <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
        <h2 class="text-lg font-semibold text-gray-900">
          {{ userToToggle.is_active ? 'Deactivate User?' : 'Activate User?' }}
        </h2>

        <p class="mt-2 text-sm text-gray-600">
          Are you sure you want to
          {{ userToToggle.is_active ? 'deactivate' : 'activate' }}
          <strong>{{ userToToggle.name }}</strong>?
          <span v-if="userToToggle.is_active">
            Their existing login tokens will be revoked.
          </span>
        </p>

        <div class="mt-6 flex justify-end gap-3">
          <button
            type="button"
            class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700"
            @click="userToToggle = null"
          >
            Cancel
          </button>

          <button
            type="button"
            class="rounded-lg px-4 py-2 text-sm font-medium text-white"
            :class="userToToggle.is_active
              ? 'bg-red-600 hover:bg-red-700'
              : 'bg-green-600 hover:bg-green-700'"
            @click="updateUserStatus"
          >
            Confirm
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
