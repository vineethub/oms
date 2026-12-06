<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'

const organizations = ref([])
const loading = ref(false)
const saving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const search = ref('')
const statusFilter = ref('')
const currentPage = ref(1)
const lastPage = ref(1)
const total = ref(0)

const showModal = ref(false)
const editingId = ref(null)

const emptyForm = () => ({
  name: '',
  slug: '',
  email: '',
  phone: '',
})

const form = ref(emptyForm())

async function fetchOrganizations(page = 1) {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get('/platform/organizations', {
      params: {
        search: search.value || undefined,
        status: statusFilter.value || undefined,
        page,
        per_page: 10,
      },
    })

    const result = response.data.data
    organizations.value = result.data || []
    currentPage.value = result.current_page
    lastPage.value = result.last_page
    total.value = result.total
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load organizations.'
  } finally {
    loading.value = false
  }
}

function openCreateModal() {
  editingId.value = null
  form.value = emptyForm()
  errorMessage.value = ''
  showModal.value = true
}

function openEditModal(organization) {
  editingId.value = organization.id
  form.value = {
    name: organization.name || '',
    slug: organization.slug || '',
    email: organization.email || '',
    phone: organization.phone || '',
  }
  errorMessage.value = ''
  showModal.value = true
}

async function saveOrganization() {
  saving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    if (editingId.value) {
      await api.put(`/platform/organizations/${editingId.value}`, form.value)
      successMessage.value = 'Organization updated successfully.'
    } else {
      await api.post('/platform/organizations', form.value)
      successMessage.value = 'Organization created successfully.'
    }

    showModal.value = false
    await fetchOrganizations(editingId.value ? currentPage.value : 1)
  } catch (error) {
    const errors = error.response?.data?.errors
    errorMessage.value = errors
      ? Object.values(errors).flat().join(' ')
      : error.response?.data?.message || 'Unable to save organization.'
  } finally {
    saving.value = false
  }
}

async function toggleStatus(organization) {
  const nextStatus = organization.status === 'active' ? 'inactive' : 'active'
  const action = nextStatus === 'active' ? 'activate' : 'deactivate'

  if (!window.confirm(`Are you sure you want to ${action} ${organization.name}?`)) {
    return
  }

  errorMessage.value = ''
  successMessage.value = ''

  try {
    await api.patch(`/platform/organizations/${organization.id}/status`, {
      status: nextStatus,
    })

    successMessage.value = `Organization ${action}d successfully.`
    await fetchOrganizations(currentPage.value)
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to update organization status.'
  }
}

function applyFilters() {
  fetchOrganizations(1)
}

function changePage(page) {
  if (page >= 1 && page <= lastPage.value) {
    fetchOrganizations(page)
  }
}

onMounted(() => fetchOrganizations())
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Platform Organizations</h1>
        <p class="mt-1 text-sm text-slate-500">
          Manage organizations registered on the OMS platform.
        </p>
      </div>

      <button
        @click="openCreateModal"
        class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"
      >
        + Create Organization
      </button>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
      <div class="rounded-xl border border-slate-200 bg-white p-5">
        <p class="text-sm text-slate-500">Total organizations</p>
        <p class="mt-2 text-2xl font-bold text-slate-900">{{ total }}</p>
      </div>
      <div class="rounded-xl border border-slate-200 bg-white p-5">
        <p class="text-sm text-slate-500">Active on current page</p>
        <p class="mt-2 text-2xl font-bold text-green-600">
          {{ organizations.filter(item => item.status === 'active').length }}
        </p>
      </div>
      <div class="rounded-xl border border-slate-200 bg-white p-5">
        <p class="text-sm text-slate-500">Inactive on current page</p>
        <p class="mt-2 text-2xl font-bold text-red-600">
          {{ organizations.filter(item => item.status === 'inactive').length }}
        </p>
      </div>
    </div>

    <div
      v-if="successMessage"
      class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700"
    >
      {{ successMessage }}
    </div>

    <div
      v-if="errorMessage && !showModal"
      class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
    >
      {{ errorMessage }}
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5">
      <div class="mb-5 flex flex-col gap-3 sm:flex-row">
        <input
          v-model="search"
          @keyup.enter="applyFilters"
          type="search"
          placeholder="Search name, email or slug..."
          class="flex-1 rounded-lg border border-slate-300 px-4 py-2.5 text-sm outline-none focus:border-blue-500"
        />

        <select
          v-model="statusFilter"
          class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm outline-none focus:border-blue-500"
        >
          <option value="">All statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>

        <button
          @click="applyFilters"
          class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-700"
        >
          Search
        </button>
      </div>

      <div v-if="loading" class="py-12 text-center text-sm text-slate-500">
        Loading organizations...
      </div>

      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[850px] text-left text-sm">
          <thead>
            <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
              <th class="px-3 py-3">Organization</th>
              <th class="px-3 py-3">Contact</th>
              <th class="px-3 py-3">Users</th>
              <th class="px-3 py-3">Customers</th>
              <th class="px-3 py-3">Products</th>
              <th class="px-3 py-3">Orders</th>
              <th class="px-3 py-3">Status</th>
              <th class="px-3 py-3">Actions</th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="organization in organizations"
              :key="organization.id"
              class="border-b border-slate-100 last:border-0"
            >
              <td class="px-3 py-4">
                <p class="font-semibold text-slate-900">{{ organization.name }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ organization.slug }}</p>
              </td>
              <td class="px-3 py-4 text-slate-600">
                <p>{{ organization.email || '—' }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ organization.phone || '—' }}</p>
              </td>
              <td class="px-3 py-4">{{ organization.users_count }}</td>
              <td class="px-3 py-4">{{ organization.customers_count }}</td>
              <td class="px-3 py-4">{{ organization.products_count }}</td>
              <td class="px-3 py-4">{{ organization.orders_count }}</td>
              <td class="px-3 py-4">
                <span
                  :class="organization.status === 'active'
                    ? 'bg-green-100 text-green-700'
                    : 'bg-red-100 text-red-700'"
                  class="rounded-full px-2.5 py-1 text-xs font-semibold"
                >
                  {{ organization.status }}
                </span>
              </td>
              <td class="px-3 py-4">
                <div class="flex items-center gap-3">
                  <button
                    @click="openEditModal(organization)"
                    class="font-medium text-blue-600 hover:text-blue-800"
                  >
                    Edit
                  </button>
                  <button
                    @click="toggleStatus(organization)"
                    :class="organization.status === 'active'
                      ? 'text-red-600 hover:text-red-800'
                      : 'text-green-600 hover:text-green-800'"
                    class="font-medium"
                  >
                    {{ organization.status === 'active' ? 'Deactivate' : 'Activate' }}
                  </button>
                </div>
              </td>
            </tr>

            <tr v-if="organizations.length === 0">
              <td colspan="8" class="px-3 py-12 text-center text-slate-500">
                No organizations found.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
        <p class="text-sm text-slate-500">
          Showing {{ organizations.length }} of {{ total }} organizations
        </p>

        <div class="flex items-center gap-2">
          <button
            @click="changePage(currentPage - 1)"
            :disabled="currentPage <= 1 || loading"
            class="rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-40"
          >
            Previous
          </button>
          <span class="text-sm text-slate-600">
            Page {{ currentPage }} of {{ lastPage }}
          </span>
          <button
            @click="changePage(currentPage + 1)"
            :disabled="currentPage >= lastPage || loading"
            class="rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-40"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <div
      v-if="showModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4"
      @click.self="showModal = false"
    >
      <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl">
        <div class="mb-5 flex items-center justify-between">
          <h2 class="text-lg font-bold text-slate-900">
            {{ editingId ? 'Edit Organization' : 'Create Organization' }}
          </h2>
          <button
            @click="showModal = false"
            class="text-xl text-slate-400 hover:text-slate-700"
          >
            &times;
          </button>
        </div>

        <div
          v-if="errorMessage"
          class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"
        >
          {{ errorMessage }}
        </div>

        <form @submit.prevent="saveOrganization" class="space-y-4">
          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Organization name *</label>
            <input
              v-model="form.name"
              required
              maxlength="255"
              class="w-full rounded-lg border border-slate-300 px-3 py-2.5 outline-none focus:border-blue-500"
            />
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Slug *</label>
            <input
              v-model="form.slug"
              required
              maxlength="255"
              pattern="[A-Za-z0-9_-]+"
              placeholder="acme-technologies"
              class="w-full rounded-lg border border-slate-300 px-3 py-2.5 outline-none focus:border-blue-500"
            />
            <p class="mt-1 text-xs text-slate-500">Use letters, numbers, hyphens or underscores.</p>
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Email</label>
            <input
              v-model="form.email"
              type="email"
              maxlength="255"
              class="w-full rounded-lg border border-slate-300 px-3 py-2.5 outline-none focus:border-blue-500"
            />
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Phone</label>
            <input
              v-model="form.phone"
              maxlength="20"
              class="w-full rounded-lg border border-slate-300 px-3 py-2.5 outline-none focus:border-blue-500"
            />
          </div>

          <div class="flex justify-end gap-3 pt-3">
            <button
              type="button"
              @click="showModal = false"
              class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="saving"
              class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
            >
              {{ saving ? 'Saving...' : 'Save Organization' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>