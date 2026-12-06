<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import api from '../services/api'

const router = useRouter()

const orders = ref([])
const loading = ref(false)
const errorMessage = ref('')

const search = ref('')
const selectedStatus = ref('')
const selectedPriority = ref('')
const selectedOrderDate = ref('')

const currentPage = ref(1)
const perPage = 10
const lastPage = ref(1)
const totalOrders = ref(0)
const from = ref(0)
const to = ref(0)

const statuses = [
  'draft',
  'pending',
  'confirmed',
  'processing',
  'ready',
  'completed',
  'cancelled',
]

const priorities = ['low', 'normal', 'high', 'urgent']

async function loadOrders() {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get('/organization/orders', {
      params: {
        page: currentPage.value,
        per_page: perPage,
        search: search.value || undefined,
        status: selectedStatus.value || undefined,
        priority: selectedPriority.value || undefined,
        order_date: selectedOrderDate.value || undefined,
      },
    })

    const paginator = response.data.data

    orders.value = paginator.data ?? []
    currentPage.value = paginator.current_page
    lastPage.value = paginator.last_page
    totalOrders.value = paginator.total
    from.value = paginator.from ?? 0
    to.value = paginator.to ?? 0
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load orders.'
  } finally {
    loading.value = false
  }
}

function changePage(page) {
  if (page >= 1 && page <= lastPage.value) {
    currentPage.value = page
    loadOrders()
  }
}

function resetFilters() {
  currentPage.value = 1
  loadOrders()
}

function clearFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedPriority.value = ''
  selectedOrderDate.value = ''
  currentPage.value = 1
}

function formatCurrency(value) {
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 2,
  }).format(Number(value || 0))
}

function formatDate(value) {
  if (!value) return '-'

  return new Date(value).toLocaleDateString('en-IN', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  })
}

function formatLabel(value) {
  if (!value) return '-'

  return value.charAt(0).toUpperCase() + value.slice(1)
}

function statusClass(status) {
  const classes = {
    draft: 'bg-gray-100 text-gray-700',
    pending: 'bg-yellow-100 text-yellow-700',
    confirmed: 'bg-blue-100 text-blue-700',
    processing: 'bg-indigo-100 text-indigo-700',
    ready: 'bg-purple-100 text-purple-700',
    completed: 'bg-green-100 text-green-700',
    cancelled: 'bg-red-100 text-red-700',
  }

  return classes[status] || 'bg-gray-100 text-gray-700'
}

function priorityClass(priority) {
  const classes = {
    low: 'bg-gray-100 text-gray-600',
    normal: 'bg-blue-50 text-blue-700',
    high: 'bg-orange-100 text-orange-700',
    urgent: 'bg-red-100 text-red-700',
  }

  return classes[priority] || 'bg-gray-100 text-gray-600'
}

let searchTimeout

watch(search, () => {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(resetFilters, 400)
})

watch(
  [selectedStatus, selectedPriority, selectedOrderDate],
  resetFilters
)

onMounted(loadOrders)
</script>

<template>
  <div class="space-y-6">
    <!-- Page heading -->
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Orders</h1>
        <p class="mt-1 text-sm text-gray-500">
          Manage and track your organization's orders.
        </p>
      </div>

      <button
        @click="router.push('/orders/create')"
        class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-blue-700"
      >
        + Create Order
      </button>
    </div>

    <!-- Error -->
    <div
      v-if="errorMessage"
      class="rounded-lg bg-red-50 p-4 text-sm text-red-700"
    >
      {{ errorMessage }}
    </div>

    <!-- Filters -->
        <div class="flex flex-col gap-4 rounded-xl bg-white p-5 shadow-sm md:flex-row md:flex-wrap">
        <!-- Search -->
        <input
            v-model="search"
            type="text"
            placeholder="Search order number or customer..."
            class="w-full rounded-lg border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-500 focus:outline-none md:flex-1"
        />

        <!-- Status -->
        <select
            v-model="selectedStatus"
            class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm md:w-48"
        >
            <option value="">All Statuses</option>
            <option
            v-for="status in statuses"
            :key="status"
            :value="status"
            >
            {{ formatLabel(status) }}
            </option>
        </select>

        <!-- Priority -->
        <select
            v-model="selectedPriority"
            class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm md:w-48"
        >
            <option value="">All Priorities</option>
            <option
            v-for="priority in priorities"
            :key="priority"
            :value="priority"
            >
            {{ formatLabel(priority) }}
            </option>
        </select>

        <!-- Order Date -->
        <input
            v-model="selectedOrderDate"
            type="date"
            class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm md:w-48"
        />

        <button
        @click="clearFilters"
        class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
        >
        Clear Filters
        </button>
        </div>

        


    <!-- Orders table -->
    <div class="overflow-hidden rounded-xl bg-white shadow-sm">
      <div v-if="loading" class="p-10 text-center text-gray-500">
        Loading orders...
      </div>

      <div v-else-if="orders.length === 0" class="p-10 text-center">
        <p class="font-medium text-gray-700">No orders found.</p>
        <p class="mt-1 text-sm text-gray-500">
          Try changing your search or filters.
        </p>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-gray-50 text-xs uppercase text-gray-500">
            <tr>
              <th class="px-6 py-4">Order Number</th>
              <th class="px-6 py-4">Customer</th>
              <th class="px-6 py-4">Order Date</th>
              <th class="px-6 py-4">Amount</th>
              <th class="px-6 py-4">Priority</th>
              <th class="px-6 py-4">Status</th>
              <th class="px-6 py-4 text-right">Actions</th>
            </tr>
          </thead>

          <tbody class="divide-y divide-gray-100">
            <tr
              v-for="order in orders"
              :key="order.id"
              class="hover:bg-gray-50"
            >
              <td class="whitespace-nowrap px-6 py-4 font-semibold text-blue-700">
                {{ order.order_number }}
              </td>

              <td class="whitespace-nowrap px-6 py-4 text-gray-700">
                {{ order.customer?.name || 'Unknown Customer' }}
              </td>

              <td class="whitespace-nowrap px-6 py-4 text-gray-600">
                {{ formatDate(order.order_date) }}
              </td>

              <td class="whitespace-nowrap px-6 py-4 font-medium text-gray-900">
                {{ formatCurrency(order.total) }}
              </td>

              <td class="whitespace-nowrap px-6 py-4">
                <span
                  :class="[
                    'rounded-full px-3 py-1 text-xs font-medium',
                    priorityClass(order.priority)
                  ]"
                >
                  {{ formatLabel(order.priority) }}
                </span>
              </td>

              <td class="whitespace-nowrap px-6 py-4">
                <span
                  :class="[
                    'rounded-full px-3 py-1 text-xs font-medium',
                    statusClass(order.status)
                  ]"
                >
                  {{ formatLabel(order.status) }}
                </span>
              </td>
              <td class="whitespace-nowrap px-6 py-4 text-right">
                <button
                    @click="router.push(`/orders/${order.id}`)"
                    class="rounded-lg border border-blue-200 px-3 py-1.5 text-sm font-medium text-blue-700 hover:bg-blue-50"
                >
                    View
                </button>
            </td>
            </tr>
          </tbody>
        </table>
      </div>

      
        <!-- Pagination -->
        <div
        v-if="!loading && totalOrders > 0"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-6 py-4"
        >
        <p class="text-sm text-gray-500">
            Showing {{ from }}–{{ to }} of {{ totalOrders }} orders
        </p>

        <div class="flex items-center gap-2">
            <button
            @click="changePage(currentPage - 1)"
            :disabled="currentPage === 1"
            class="rounded-lg border border-gray-300 px-3 py-2 text-sm disabled:opacity-40"
            >
            Previous
            </button>

            <span class="px-2 text-sm text-gray-600">
            Page {{ currentPage }} of {{ lastPage }}
            </span>

            <button
            @click="changePage(currentPage + 1)"
            :disabled="currentPage === lastPage"
            class="rounded-lg border border-gray-300 px-3 py-2 text-sm disabled:opacity-40"
            >
            Next
            </button>
         </div>
        </div>
    </div>
  </div>
</template>
