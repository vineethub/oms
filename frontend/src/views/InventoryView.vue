<script setup>
import { ref, onMounted, watch } from 'vue'
import api from '../services/api'

const products = ref([])
const loading = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const selectedProductId = ref('')
const transactions = ref([])
const historyLoading = ref(false)
const historyPage = ref(1)
const historyLastPage = ref(1)
const historyTotal = ref(0)

const saving = ref(false)
const form = ref({
  type: 'addition',
  quantity: 1,
  reason: '',
})

async function loadProducts() {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get('/organization/products', {
      params: { per_page: 100 },
    })

    const paginator = response.data.data
    products.value = paginator.data ?? []

    if (products.value.length && !selectedProductId.value) {
      selectedProductId.value = String(products.value[0].id)
    }
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load products.'
  } finally {
    loading.value = false
  }
}

const selectedProduct = () =>
  products.value.find(
    product => String(product.id) === String(selectedProductId.value),
  )

async function loadHistory(page = 1) {
  if (!selectedProductId.value) {
    transactions.value = []
    return
  }

  historyLoading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get(
      `/organization/products/${selectedProductId.value}/inventory-transactions`,
      { params: { page } },
    )

    const paginator = response.data.data
    transactions.value = paginator.data ?? []
    historyPage.value = paginator.current_page
    historyLastPage.value = paginator.last_page
    historyTotal.value = paginator.total
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load inventory history.'
  } finally {
    historyLoading.value = false
  }
}

async function adjustStock() {
  errorMessage.value = ''
  successMessage.value = ''

  const quantity = Number(form.value.quantity)

  if (!selectedProductId.value) {
    errorMessage.value = 'Please select a product.'
    return
  }

  if (!Number.isInteger(quantity) || quantity < 1) {
    errorMessage.value = 'Quantity must be a whole number greater than zero.'
    return
  }

  const product = selectedProduct()

  if (
    form.value.type === 'subtraction' &&
    quantity > Number(product?.stock_quantity ?? 0)
  ) {
    errorMessage.value = 'Insufficient stock available.'
    return
  }

  saving.value = true

  try {
    const response = await api.post(
      `/organization/products/${selectedProductId.value}/adjust-stock`,
      {
        type: form.value.type,
        quantity,
        reason: form.value.reason.trim() || null,
      },
    )

    const updatedProduct = response.data.data.product
    const index = products.value.findIndex(
      item => item.id === updatedProduct.id,
    )

    if (index !== -1) {
      products.value[index] = updatedProduct
    }

    successMessage.value = response.data.message || 'Stock adjusted successfully.'

    form.value = {
      type: 'addition',
      quantity: 1,
      reason: '',
    }

    await loadHistory(1)
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to adjust stock.'
  } finally {
    saving.value = false
  }
}

function changeHistoryPage(page) {
  if (page >= 1 && page <= historyLastPage.value) {
    loadHistory(page)
  }
}

function formatDate(date) {
  if (!date) return '—'

  return new Date(date).toLocaleString('en-IN', {
    dateStyle: 'medium',
    timeStyle: 'short',
  })
}

watch(selectedProductId, () => {
  successMessage.value = ''
  loadHistory(1)
})

onMounted(loadProducts)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Inventory Management</h1>
        <p class="mt-1 text-sm text-gray-500">
          Monitor stock levels and record stock adjustments.
        </p>
      </div>
      <button
        type="button"
        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
        @click="loadProducts"
      >
        Refresh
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

    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
      <div class="mb-4">
        <h2 class="text-lg font-semibold text-gray-900">Product Stock</h2>
        <p class="text-sm text-gray-500">Select a product to view and adjust its stock.</p>
      </div>

      <div v-if="loading" class="py-8 text-center text-sm text-gray-500">
        Loading products...
      </div>

      <div v-else-if="!products.length" class="py-8 text-center text-sm text-gray-500">
        No products found.
      </div>

      <template v-else>
        <div class="mb-5 max-w-md">
          <label class="mb-1 block text-sm font-medium text-gray-700">
            Select Product
          </label>
          <select
            v-model="selectedProductId"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
          >
            <option
              v-for="product in products"
              :key="product.id"
              :value="String(product.id)"
            >
              {{ product.name }} ({{ product.sku }})
            </option>
          </select>
        </div>

        <div v-if="selectedProduct()" class="grid gap-4 sm:grid-cols-3">
          <div class="rounded-lg bg-gray-50 p-4">
            <p class="text-sm text-gray-500">Product</p>
            <p class="mt-1 font-semibold text-gray-900">
              {{ selectedProduct().name }}
            </p>
            <p class="text-xs text-gray-500">{{ selectedProduct().sku }}</p>
          </div>

          <div class="rounded-lg bg-gray-50 p-4">
            <p class="text-sm text-gray-500">Available Stock</p>
            <p class="mt-1 text-2xl font-bold text-gray-900">
              {{ selectedProduct().stock_quantity ?? 0 }}
            </p>
          </div>

          <div class="rounded-lg bg-gray-50 p-4">
            <p class="text-sm text-gray-500">Product Status</p>
            <p class="mt-1 font-semibold capitalize text-gray-900">
              {{ selectedProduct().status }}
            </p>
          </div>
        </div>
      </template>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
      <h2 class="text-lg font-semibold text-gray-900">Adjust Stock</h2>
      <p class="mb-5 text-sm text-gray-500">
        Record incoming stock or remove damaged/used stock.
      </p>

      <form class="grid gap-4 md:grid-cols-2" @submit.prevent="adjustStock">
        <div>
          <label class="mb-1 block text-sm font-medium text-gray-700">
            Adjustment Type
          </label>
          <select
            v-model="form.type"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500"
          >
            <option value="addition">Add Stock</option>
            <option value="subtraction">Remove Stock</option>
          </select>
        </div>

        <div>
          <label class="mb-1 block text-sm font-medium text-gray-700">
            Quantity
          </label>
          <input
            v-model.number="form.quantity"
            type="number"
            min="1"
            step="1"
            required
            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500"
          />
        </div>

        <div class="md:col-span-2">
          <label class="mb-1 block text-sm font-medium text-gray-700">
            Reason (Optional)
          </label>
          <input
            v-model="form.reason"
            type="text"
            maxlength="255"
            placeholder="e.g. New stock received, damaged items"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500"
          />
        </div>

        <div class="md:col-span-2">
          <button
            type="submit"
            :disabled="saving || loading || !products.length"
            class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
          >
            {{ saving ? 'Saving...' : 'Update Stock' }}
          </button>
        </div>
      </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
      <div class="flex flex-col gap-1 border-b border-gray-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="text-lg font-semibold text-gray-900">Stock Transaction History</h2>
          <p class="text-sm text-gray-500">
            {{ historyTotal }} transaction(s)
          </p>
        </div>
        <button
          type="button"
          :disabled="!selectedProductId"
          class="text-sm font-medium text-indigo-600 hover:text-indigo-800 disabled:opacity-50"
          @click="loadHistory(historyPage)"
        >
          Refresh History
        </button>
      </div>

      <div v-if="historyLoading" class="p-8 text-center text-sm text-gray-500">
        Loading transaction history...
      </div>

      <div v-else-if="!transactions.length" class="p-8 text-center text-sm text-gray-500">
        No stock transactions found for this product.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
          <thead class="bg-gray-50">
            <tr>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">Date</th>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">Type</th>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">Quantity</th>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">Previous</th>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">New Stock</th>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">Reason</th>
              <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-gray-500">Updated By</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="transaction in transactions" :key="transaction.id">
              <td class="whitespace-nowrap px-5 py-3 text-sm text-gray-600">
                {{ formatDate(transaction.created_at) }}
              </td>
              <td class="px-5 py-3 text-sm">
                <span
                  class="rounded-full px-2.5 py-1 text-xs font-medium capitalize"
                  :class="transaction.type === 'addition'
                    ? 'bg-green-100 text-green-700'
                    : 'bg-red-100 text-red-700'"
                >
                  {{ transaction.type }}
                </span>
              </td>
              <td class="px-5 py-3 text-sm font-medium text-gray-900">
                {{ transaction.quantity }}
              </td>
              <td class="px-5 py-3 text-sm text-gray-600">
                {{ transaction.previous_quantity }}
              </td>
              <td class="px-5 py-3 text-sm font-semibold text-gray-900">
                {{ transaction.new_quantity }}
              </td>
              <td class="px-5 py-3 text-sm text-gray-600">
                {{ transaction.reason || '—' }}
              </td>
              <td class="px-5 py-3 text-sm text-gray-600">
                {{ transaction.user?.name || '—' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div
        v-if="historyLastPage > 1"
        class="flex items-center justify-between border-t border-gray-200 px-5 py-4"
      >
        <p class="text-sm text-gray-500">
          Page {{ historyPage }} of {{ historyLastPage }}
        </p>
        <div class="flex gap-2">
          <button
            type="button"
            :disabled="historyPage <= 1"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm disabled:opacity-40"
            @click="changeHistoryPage(historyPage - 1)"
          >
            Previous
          </button>
          <button
            type="button"
            :disabled="historyPage >= historyLastPage"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm disabled:opacity-40"
            @click="changeHistoryPage(historyPage + 1)"
          >
            Next
          </button>
        </div>
      </div>
    </div>
  </div>
</template>