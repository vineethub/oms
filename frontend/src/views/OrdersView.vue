<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import api from '../services/api'
import { usePermissions } from '../composables/usePermissions'
import BaseButton from '../components/ui/BaseButton.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import PaginationBar from '../components/ui/PaginationBar.vue'
import SkeletonLoader from '../components/ui/SkeletonLoader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import ErrorState from '../components/ui/ErrorState.vue'

const router = useRouter()
const { canManageOrders } = usePermissions()

const orders = ref([])
const loading = ref(false)
const errorMessage = ref('')

const search = ref('')
const selectedStatus = ref('')
const selectedPriority = ref('')
const dateFrom = ref('')
const dateTo = ref('')
const sortBy = ref('created_at')
const sortDir = ref('desc')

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

const sortOptions = [
  { value: 'created_at', label: 'Created Date' },
  { value: 'order_date', label: 'Order Date' },
  { value: 'total', label: 'Total Amount' },
  { value: 'status', label: 'Status' },
  { value: 'priority', label: 'Priority' },
  { value: 'customer', label: 'Customer Name' },
]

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
        date_from: dateFrom.value || undefined,
        date_to: dateTo.value || undefined,
        sort_by: sortBy.value,
        sort_dir: sortDir.value,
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
  dateFrom.value = ''
  dateTo.value = ''
  sortBy.value = 'created_at'
  sortDir.value = 'desc'
  currentPage.value = 1
  loadOrders()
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

let searchTimeout
watch(search, () => {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(resetFilters, 350)
})

watch([selectedStatus, selectedPriority, dateFrom, dateTo, sortBy, sortDir], resetFilters)

onMounted(loadOrders)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Orders</h1>
        <p class="mt-1 text-sm text-slate-500">
          Search, filter, sort, and track organization orders.
        </p>
      </div>

      <BaseButton v-if="canManageOrders" @click="router.push('/orders/create')">
        + Create Order
      </BaseButton>
    </div>

    <ErrorState
      v-if="errorMessage"
      :message="errorMessage"
      @retry="loadOrders"
    />

    <!-- Search, Filters & Sorting -->
    <div class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
      <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
        <input
          v-model="search"
          type="text"
          placeholder="Search order #, customer name/email, product, SKU, or assignee..."
          class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm focus:border-blue-500 focus:outline-none md:col-span-5"
        />

        <select
          v-model="selectedStatus"
          class="rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm md:col-span-2"
        >
          <option value="">All Statuses</option>
          <option v-for="status in statuses" :key="status" :value="status">
            {{ formatLabel(status) }}
          </option>
        </select>

        <select
          v-model="selectedPriority"
          class="rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm md:col-span-2"
        >
          <option value="">All Priorities</option>
          <option v-for="priority in priorities" :key="priority" :value="priority">
            {{ formatLabel(priority) }}
          </option>
        </select>

        <div class="flex gap-2 md:col-span-3">
          <select
            v-model="sortBy"
            class="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
          >
            <option v-for="opt in sortOptions" :key="opt.value" :value="opt.value">
              Sort: {{ opt.label }}
            </option>
          </select>

          <button
            type="button"
            class="rounded-lg border border-slate-300 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            @click="sortDir = sortDir === 'asc' ? 'desc' : 'asc'"
          >
            {{ sortDir === 'asc' ? '↑ Asc' : '↓ Desc' }}
          </button>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
          <label class="flex items-center gap-2 text-xs font-medium text-slate-600">
            From
            <input
              v-model="dateFrom"
              type="date"
              class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
            />
          </label>
          <label class="flex items-center gap-2 text-xs font-medium text-slate-600">
            To
            <input
              v-model="dateTo"
              type="date"
              class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
            />
          </label>
        </div>

        <BaseButton variant="secondary" size="sm" @click="clearFilters">
          Clear Filters
        </BaseButton>
      </div>
    </div>

    <!-- Orders table -->
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
      <SkeletonLoader v-if="loading" :rows="6" />

      <EmptyState
        v-else-if="orders.length === 0"
        title="No orders found."
        description="Try changing your filters or create a new order."
      >
        <template v-if="canManageOrders" #action>
          <BaseButton size="sm" @click="router.push('/orders/create')">
            Create New Order
          </BaseButton>
        </template>
      </EmptyState>

      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr>
              <th class="px-6 py-4 font-semibold">Order Number</th>
              <th class="px-6 py-4 font-semibold">Customer</th>
              <th class="px-6 py-4 font-semibold">Assigned To</th>
              <th class="px-6 py-4 font-semibold">Order Date</th>
              <th class="px-6 py-4 font-semibold">Amount</th>
              <th class="px-6 py-4 font-semibold">Priority</th>
              <th class="px-6 py-4 font-semibold">Status</th>
              <th class="px-6 py-4 text-right font-semibold">Actions</th>
            </tr>
          </thead>

          <tbody class="divide-y divide-slate-100">
            <tr v-for="order in orders" :key="order.id" class="hover:bg-slate-50">
              <td class="whitespace-nowrap px-6 py-4 font-semibold text-blue-700">
                {{ order.order_number }}
              </td>
              <td class="whitespace-nowrap px-6 py-4 text-slate-700">
                <div>{{ order.customer?.name || 'Unknown Customer' }}</div>
                <div v-if="order.customer?.email" class="text-xs text-slate-400">
                  {{ order.customer.email }}
                </div>
              </td>
              <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                {{ order.assignee?.name || 'Unassigned' }}
              </td>
              <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                {{ formatDate(order.order_date) }}
              </td>
              <td class="whitespace-nowrap px-6 py-4 font-medium text-slate-900">
                {{ formatCurrency(order.total) }}
              </td>
              <td class="whitespace-nowrap px-6 py-4">
                <StatusBadge :value="order.priority" kind="priority" />
              </td>
              <td class="whitespace-nowrap px-6 py-4">
                <StatusBadge :value="order.status" />
              </td>
              <td class="whitespace-nowrap px-6 py-4 text-right">
                <BaseButton
                  variant="secondary"
                  size="sm"
                  @click="router.push(`/orders/${order.id}`)"
                >
                  View
                </BaseButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <PaginationBar
        v-if="!loading"
        :from="from"
        :to="to"
        :total="totalOrders"
        :current-page="currentPage"
        :last-page="lastPage"
        item-label="orders"
        @change="changePage"
      />
    </div>
  </div>
</template>
