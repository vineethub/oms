<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'

const logs = ref([])
const pagination = ref(null)
const loading = ref(false)
const errorMessage = ref('')

const filters = ref({
  search: '',
  action: '',
  from_date: '',
  to_date: '',
})

async function fetchLogs(page = 1) {
  loading.value = true
  errorMessage.value = ''

  try {
    const params = {
      page,
      per_page: 20,
    }

    Object.entries(filters.value).forEach(([key, value]) => {
      if (value) params[key] = value
    })

    const response = await api.get('/organization/audit-logs', { params })
    const data = response.data.data

    logs.value = data.data || []
    pagination.value = data
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load audit logs.'
  } finally {
    loading.value = false
  }
}

function applyFilters() {
  fetchLogs(1)
}

function resetFilters() {
  filters.value = {
    search: '',
    action: '',
    from_date: '',
    to_date: '',
  }
  fetchLogs(1)
}

function formatDate(value) {
  if (!value) return '—'

  return new Date(value).toLocaleString('en-IN', {
    dateStyle: 'medium',
    timeStyle: 'short',
  })
}

function subjectName(value) {
  if (!value) return '—'
  return value.split('\\').pop()
}

function actionClass(action) {
  const value = (action || '').toLowerCase()

  if (value.includes('delete') || value.includes('cancel')) {
    return 'bg-red-100 text-red-700'
  }

  if (value.includes('create') || value.includes('add')) {
    return 'bg-green-100 text-green-700'
  }

  if (value.includes('update') || value.includes('assign')) {
    return 'bg-blue-100 text-blue-700'
  }

  return 'bg-slate-100 text-slate-700'
}

onMounted(() => fetchLogs())
</script>

<template>
  <div>
    <div class="mb-6">
      <h1 class="text-2xl font-bold text-slate-800">Audit Logs</h1>
      <p class="mt-1 text-sm text-slate-500">
        Track activities and changes made within your organization.
      </p>
    </div>

    <div class="mb-6 rounded-xl border border-slate-200 bg-white p-5">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">
            Search
          </label>
          <input
            v-model="filters.search"
            @keyup.enter="applyFilters"
            type="text"
            placeholder="Search action, description, user..."
            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
          />
        </div>

        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">
            Action
          </label>
          <input
            v-model="filters.action"
            @keyup.enter="applyFilters"
            type="text"
            placeholder="e.g. created, updated"
            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
          />
        </div>

        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">
            From date
          </label>
          <input
            v-model="filters.from_date"
            type="date"
            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
          />
        </div>

        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">
            To date
          </label>
          <input
            v-model="filters.to_date"
            type="date"
            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
          />
        </div>
      </div>

      <div class="mt-4 flex flex-wrap gap-2">
        <button
          @click="applyFilters"
          class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
        >
          Apply Filters
        </button>
        <button
          @click="resetFilters"
          class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
        >
          Reset
        </button>
      </div>
    </div>

    <div
      v-if="errorMessage"
      class="mb-4 rounded-lg bg-red-50 p-4 text-sm text-red-700"
    >
      {{ errorMessage }}
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
        <h2 class="font-semibold text-slate-800">Activity History</h2>
        <span class="text-sm text-slate-500">
          {{ pagination?.total || 0 }} records
        </span>
      </div>

      <div v-if="loading" class="p-10 text-center text-sm text-slate-500">
        Loading audit logs...
      </div>

      <div v-else-if="logs.length === 0" class="p-10 text-center text-sm text-slate-500">
        No audit logs found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr>
              <th class="px-5 py-3 font-semibold">Date & Time</th>
              <th class="px-5 py-3 font-semibold">User</th>
              <th class="px-5 py-3 font-semibold">Action</th>
              <th class="px-5 py-3 font-semibold">Description</th>
              <th class="px-5 py-3 font-semibold">Subject</th>
              <th class="px-5 py-3 font-semibold">Subject ID</th>
            </tr>
          </thead>

          <tbody class="divide-y divide-slate-100">
            <tr v-for="log in logs" :key="log.id" class="hover:bg-slate-50">
              <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                {{ formatDate(log.created_at) }}
              </td>
              <td class="px-5 py-4">
                <p class="font-medium text-slate-800">
                  {{ log.user?.name || 'System' }}
                </p>
                <p class="text-xs text-slate-500">
                  {{ log.user?.email || '' }}
                </p>
              </td>
              <td class="px-5 py-4">
                <span
                  class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium"
                  :class="actionClass(log.action)"
                >
                  {{ log.action }}
                </span>
              </td>
              <td class="max-w-sm px-5 py-4 text-slate-600">
                {{ log.description || '—' }}
              </td>
              <td class="px-5 py-4 text-slate-600">
                {{ subjectName(log.subject_type) }}
              </td>
              <td class="px-5 py-4 text-slate-600">
                {{ log.subject_id }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div
        v-if="pagination && pagination.last_page > 1"
        class="flex items-center justify-between border-t border-slate-200 px-5 py-4"
      >
        <p class="text-sm text-slate-500">
          Page {{ pagination.current_page }} of {{ pagination.last_page }}
        </p>

        <div class="flex gap-2">
          <button
            @click="fetchLogs(pagination.current_page - 1)"
            :disabled="pagination.current_page <= 1 || loading"
            class="rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:cursor-not-allowed disabled:opacity-40"
          >
            Previous
          </button>
          <button
            @click="fetchLogs(pagination.current_page + 1)"
            :disabled="pagination.current_page >= pagination.last_page || loading"
            class="rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:cursor-not-allowed disabled:opacity-40"
          >
            Next
          </button>
        </div>
      </div>
    </div>
  </div>
</template>