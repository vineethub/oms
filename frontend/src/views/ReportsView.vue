<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '../services/api'

const activeTab = ref('sales')
const fromDate = ref('')
const toDate = ref('')
const lowStockOnly = ref(false)

const loading = ref(false)
const errorMessage = ref('')

const salesData = ref(null)
const ordersData = ref(null)
const productData = ref(null)
const inventoryData = ref(null)

const productPage = ref(1)
const inventoryPage = ref(1)

const tabs = [
  { key: 'sales', label: 'Sales Report' },
  { key: 'orders', label: 'Orders Report' },
  { key: 'products', label: 'Product Performance' },
  { key: 'inventory', label: 'Inventory Report' },
]

const filters = computed(() => ({
  ...(fromDate.value ? { from_date: fromDate.value } : {}),
  ...(toDate.value ? { to_date: toDate.value } : {}),
}))

const salesSummary = computed(() => salesData.value?.summary ?? {})
const ordersSummary = computed(() => ordersData.value?.summary ?? {})
const stockSummary = computed(() => inventoryData.value?.stock_summary ?? {})
const movementSummary = computed(() => inventoryData.value?.movement_summary ?? {})

const dailySales = computed(() => salesData.value?.daily_sales ?? [])
const ordersByStatus = computed(() => ordersData.value?.orders_by_status ?? [])
const ordersByPriority = computed(() => ordersData.value?.orders_by_priority ?? [])
const products = computed(() => productData.value?.products?.data ?? [])
const inventoryProducts = computed(() => inventoryData.value?.products?.data ?? [])
const transactionsByType = computed(() => inventoryData.value?.transactions_by_type ?? [])

const productPagination = computed(() => productData.value?.products ?? {})
const inventoryPagination = computed(() => inventoryData.value?.products ?? {})

const maxDailyRevenue = computed(() =>
  Math.max(...dailySales.value.map(item => Number(item.revenue)), 1)
)

const maxStatusCount = computed(() =>
  Math.max(...ordersByStatus.value.map(item => Number(item.total)), 1)
)

const maxPriorityCount = computed(() =>
  Math.max(...ordersByPriority.value.map(item => Number(item.total)), 1)
)

function money(value) {
  return `₹${Number(value ?? 0).toLocaleString('en-IN', {
    maximumFractionDigits: 2,
  })}`
}

function number(value) {
  return Number(value ?? 0).toLocaleString('en-IN')
}

function barWidth(value, maximum) {
  return `${Math.max((Number(value) / maximum) * 100, 2)}%`
}

async function loadReports() {
  loading.value = true
  errorMessage.value = ''

  try {
    const [sales, orders, productPerformance, inventory] = await Promise.all([
      api.get('/organization/reports/sales', { params: filters.value }),
      api.get('/organization/reports/orders', { params: filters.value }),
      api.get('/organization/reports/product-performance', {
        params: { ...filters.value, per_page: 10, page: productPage.value },
      }),
      api.get('/organization/reports/inventory', {
        params: {
          ...filters.value,
          per_page: 10,
          page: inventoryPage.value,
          low_stock: lowStockOnly.value ? 1 : 0,
        },
      }),
    ])

    salesData.value = sales.data.data ?? sales.data
    ordersData.value = orders.data.data ?? orders.data
    productData.value = productPerformance.data.data ?? productPerformance.data
    inventoryData.value = inventory.data.data ?? inventory.data
  } catch (error) {
    console.error('Reports API error:', error)
    errorMessage.value =
      error.response?.data?.message || 'Unable to load reports.'
  } finally {
    loading.value = false
  }
}

function applyFilters() {
  productPage.value = 1
  inventoryPage.value = 1
  loadReports()
}

function changeProductPage(page) {
  if (page < 1 || page > (productPagination.value.last_page ?? 1)) return
  productPage.value = page
  loadReports()
}

function changeInventoryPage(page) {
  if (page < 1 || page > (inventoryPagination.value.last_page ?? 1)) return
  inventoryPage.value = page
  loadReports()
}

function formatDate(value) {
  if (!value) return '-'
  return new Date(`${value}T00:00:00`).toLocaleDateString('en-IN')
}

onMounted(loadReports)
</script>

<template>
  <div class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold text-slate-900">Reports & Analytics</h1>
      <p class="mt-1 text-sm text-slate-500">
        Monitor sales, orders, product performance and inventory.
      </p>
    </div>

    <!-- Date filters -->
    <section class="flex flex-wrap items-end gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-600">From date</label>
        <input
          v-model="fromDate"
          type="date"
          :max="toDate || undefined"
          class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
        />
      </div>

      <div>
        <label class="mb-1 block text-sm font-medium text-slate-600">To date</label>
        <input
          v-model="toDate"
          type="date"
          :min="fromDate || undefined"
          class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
        />
      </div>

      <label class="flex items-center gap-2 pb-2 text-sm text-slate-600">
        <input v-model="lowStockOnly" type="checkbox" class="rounded border-slate-300" />
        Low stock only
      </label>

      <button
        @click="applyFilters"
        class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-blue-700"
      >
        Apply Filters
      </button>

      <button
        @click="fromDate = ''; toDate = ''; lowStockOnly = false; applyFilters()"
        class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50"
      >
        Reset
      </button>
    </section>

    <!-- Report tabs -->
    <div class="flex flex-wrap gap-2 border-b border-slate-200">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        @click="activeTab = tab.key"
        class="border-b-2 px-4 py-3 text-sm font-medium transition"
        :class="activeTab === tab.key
          ? 'border-blue-600 text-blue-600'
          : 'border-transparent text-slate-500 hover:text-slate-800'"
      >
        {{ tab.label }}
      </button>
    </div>

    <div v-if="loading" class="rounded-xl border border-slate-200 bg-white p-10 text-center">
      <p class="text-sm text-slate-500">Loading reports...</p>
    </div>

    <div v-else-if="errorMessage" class="rounded-xl border border-red-200 bg-red-50 p-5">
      <p class="text-sm text-red-700">{{ errorMessage }}</p>
      <button @click="loadReports" class="mt-3 text-sm font-semibold text-red-700 underline">
        Try again
      </button>
    </div>

    <template v-else>
      <!-- Sales report -->
      <div v-if="activeTab === 'sales'" class="space-y-6">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <div v-for="stat in [
            { label: 'Completed Orders', value: number(salesSummary.total_orders) },
            { label: 'Total Revenue', value: money(salesSummary.total_revenue) },
            { label: 'Total Discount', value: money(salesSummary.total_discount) },
            { label: 'Average Order Value', value: money(salesSummary.average_order_value) },
          ]" :key="stat.label" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-slate-500">{{ stat.label }}</p>
            <p class="mt-3 text-2xl font-bold text-slate-900">{{ stat.value }}</p>
          </div>
        </div>

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 class="text-lg font-bold text-slate-900">Daily Sales</h2>
          <p class="mt-1 text-sm text-slate-500">Revenue from completed orders by order date.</p>

          <div v-if="dailySales.length" class="mt-6 space-y-4">
            <div v-for="item in dailySales" :key="item.date" class="grid grid-cols-[90px_1fr_110px] items-center gap-3">
              <span class="text-xs text-slate-500">{{ formatDate(item.date) }}</span>
              <div class="h-3 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-blue-600" :style="{ width: barWidth(item.revenue, maxDailyRevenue) }"></div>
              </div>
              <span class="text-right text-xs font-semibold text-slate-700">{{ money(item.revenue) }}</span>
            </div>
          </div>
          <p v-else class="mt-6 text-sm text-slate-500">No completed sales found for this period.</p>

          <div class="mt-6 grid grid-cols-1 gap-4 border-t border-slate-100 pt-5 sm:grid-cols-3">
            <div>
              <p class="text-xs text-slate-500">Subtotal</p>
              <p class="mt-1 font-semibold text-slate-800">{{ money(salesSummary.total_subtotal) }}</p>
            </div>
            <div>
              <p class="text-xs text-slate-500">Tax</p>
              <p class="mt-1 font-semibold text-slate-800">{{ money(salesSummary.total_tax) }}</p>
            </div>
            <div>
              <p class="text-xs text-slate-500">Revenue</p>
              <p class="mt-1 font-semibold text-slate-800">{{ money(salesSummary.total_revenue) }}</p>
            </div>
          </div>
        </section>
      </div>

      <!-- Orders report -->
      <div v-else-if="activeTab === 'orders'" class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 class="text-lg font-bold text-slate-900">Orders by Status</h2>
          <p class="mt-1 text-sm text-slate-500">Total orders: {{ number(ordersSummary.total_orders) }}</p>

          <div v-if="ordersByStatus.length" class="mt-6 space-y-5">
            <div v-for="item in ordersByStatus" :key="item.status">
              <div class="mb-2 flex justify-between text-sm">
                <span class="capitalize text-slate-600">{{ item.status }}</span>
                <span class="font-semibold text-slate-800">{{ number(item.total) }}</span>
              </div>
              <div class="h-3 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-blue-600" :style="{ width: barWidth(item.total, maxStatusCount) }"></div>
              </div>
            </div>
          </div>
          <p v-else class="mt-6 text-sm text-slate-500">No orders found.</p>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 class="text-lg font-bold text-slate-900">Orders by Priority</h2>
          <p class="mt-1 text-sm text-slate-500">Distribution across priority levels.</p>

          <div v-if="ordersByPriority.length" class="mt-6 space-y-5">
            <div v-for="item in ordersByPriority" :key="item.priority">
              <div class="mb-2 flex justify-between text-sm">
                <span class="capitalize text-slate-600">{{ item.priority }}</span>
                <span class="font-semibold text-slate-800">{{ number(item.total) }}</span>
              </div>
              <div class="h-3 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-indigo-500" :style="{ width: barWidth(item.total, maxPriorityCount) }"></div>
              </div>
            </div>
          </div>
          <p v-else class="mt-6 text-sm text-slate-500">No priority data found.</p>
        </section>
      </div>

      <!-- Product performance -->
      <section v-else-if="activeTab === 'products'" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 p-5">
          <h2 class="text-lg font-bold text-slate-900">Product Performance</h2>
          <p class="mt-1 text-sm text-slate-500">Ranked by quantity sold in completed orders.</p>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
              <tr>
                <th class="px-5 py-3">Product</th>
                <th class="px-5 py-3">SKU</th>
                <th class="px-5 py-3 text-right">Quantity Sold</th>
                <th class="px-5 py-3 text-right">Orders</th>
                <th class="px-5 py-3 text-right">Revenue</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="product in products" :key="product.product_id">
                <td class="px-5 py-4 font-medium text-slate-800">{{ product.product_name }}</td>
                <td class="px-5 py-4 text-slate-500">{{ product.product_sku }}</td>
                <td class="px-5 py-4 text-right text-slate-700">{{ number(product.total_quantity_sold) }}</td>
                <td class="px-5 py-4 text-right text-slate-700">{{ number(product.total_orders) }}</td>
                <td class="px-5 py-4 text-right font-semibold text-slate-800">{{ money(product.total_revenue) }}</td>
              </tr>
              <tr v-if="!products.length">
                <td colspan="5" class="px-5 py-8 text-center text-slate-500">No product sales found.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="flex items-center justify-between border-t border-slate-100 px-5 py-4 text-sm">
          <span class="text-slate-500">
            Page {{ productPagination.current_page ?? 1 }} of {{ productPagination.last_page ?? 1 }}
          </span>
          <div class="flex gap-2">
            <button @click="changeProductPage(productPage - 1)" :disabled="productPage <= 1" class="rounded-lg border px-3 py-1.5 disabled:opacity-40">Previous</button>
            <button @click="changeProductPage(productPage + 1)" :disabled="productPage >= (productPagination.last_page ?? 1)" class="rounded-lg border px-3 py-1.5 disabled:opacity-40">Next</button>
          </div>
        </div>
      </section>

      <!-- Inventory report -->
      <div v-else-if="activeTab === 'inventory'" class="space-y-6">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-slate-500">Total Products</p>
            <p class="mt-3 text-2xl font-bold text-slate-900">{{ number(stockSummary.total_products) }}</p>
          </div>
          <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-slate-500">Low Stock Products</p>
            <p class="mt-3 text-2xl font-bold text-red-600">{{ number(stockSummary.low_stock_products) }}</p>
          </div>
          <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-slate-500">Stock Transactions</p>
            <p class="mt-3 text-2xl font-bold text-slate-900">{{ number(movementSummary.total_transactions) }}</p>
          </div>
        </div>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
          <div class="border-b border-slate-100 p-5">
            <h2 class="text-lg font-bold text-slate-900">Current Stock</h2>
            <p class="mt-1 text-sm text-slate-500">Products ordered by lowest stock quantity.</p>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
              <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                  <th class="px-5 py-3">Product</th>
                  <th class="px-5 py-3">SKU</th>
                  <th class="px-5 py-3 text-right">Stock</th>
                  <th class="px-5 py-3 text-right">Price</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="product in inventoryProducts" :key="product.id">
                  <td class="px-5 py-4 font-medium text-slate-800">{{ product.name }}</td>
                  <td class="px-5 py-4 text-slate-500">{{ product.sku }}</td>
                  <td class="px-5 py-4 text-right">
                    <span :class="product.stock_quantity <= 5 ? 'font-semibold text-red-600' : 'text-slate-700'">
                      {{ number(product.stock_quantity) }}
                    </span>
                  </td>
                  <td class="px-5 py-4 text-right text-slate-700">{{ money(product.price) }}</td>
                </tr>
                <tr v-if="!inventoryProducts.length">
                  <td colspan="4" class="px-5 py-8 text-center text-slate-500">No products found.</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="flex items-center justify-between border-t border-slate-100 px-5 py-4 text-sm">
            <span class="text-slate-500">
              Page {{ inventoryPagination.current_page ?? 1 }} of {{ inventoryPagination.last_page ?? 1 }}
            </span>
            <div class="flex gap-2">
              <button @click="changeInventoryPage(inventoryPage - 1)" :disabled="inventoryPage <= 1" class="rounded-lg border px-3 py-1.5 disabled:opacity-40">Previous</button>
              <button @click="changeInventoryPage(inventoryPage + 1)" :disabled="inventoryPage >= (inventoryPagination.last_page ?? 1)" class="rounded-lg border px-3 py-1.5 disabled:opacity-40">Next</button>
            </div>
          </div>
        </section>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-sm text-slate-500">Units Added</p>
            <p class="mt-2 text-xl font-bold text-green-600">{{ number(movementSummary.total_additions) }}</p>
          </div>
          <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-sm text-slate-500">Units Subtracted</p>
            <p class="mt-2 text-xl font-bold text-red-600">{{ number(movementSummary.total_subtractions) }}</p>
          </div>
          <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-sm text-slate-500">Transactions</p>
            <p class="mt-2 text-xl font-bold text-slate-900">{{ number(movementSummary.total_transactions) }}</p>
          </div>
        </div>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
          <h2 class="text-lg font-bold text-slate-900">Stock Movement Summary</h2>
          <div v-if="transactionsByType.length" class="mt-4 space-y-3">
            <div v-for="item in transactionsByType" :key="item.type" class="flex items-center justify-between border-b border-slate-100 pb-3 text-sm last:border-0">
              <span class="capitalize text-slate-600">{{ item.type }}</span>
              <span class="font-semibold text-slate-800">
                {{ number(item.total_quantity) }} units · {{ number(item.total_transactions) }} transactions
              </span>
            </div>
          </div>
          <p v-else class="mt-4 text-sm text-slate-500">No stock movements found for this period.</p>
        </section>
      </div>
    </template>
  </div>
</template>