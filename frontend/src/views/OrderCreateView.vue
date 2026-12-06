
<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import api from '../services/api'

const router = useRouter()

const customers = ref([])
const products = ref([])

const loading = ref(false)
const submitting = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const customerId = ref('')
const orderDate = ref(new Date().toLocaleDateString('en-CA'))
const priority = ref('normal')
const discount = ref(0)
const initialNote = ref('')

const items = ref([
  { product_id: '', quantity: 1 },
])

// Load every page from a paginated API.
async function loadAllPages(endpoint) {
  const records = []
  let page = 1
  let lastPage = 1

  do {
    const response = await api.get(endpoint, {
      params: { page },
    })

    const paginator = response.data.data

    records.push(...(paginator.data ?? []))
    lastPage = paginator.last_page ?? 1
    page++
  } while (page <= lastPage)

  return records
}

async function loadFormData() {
  loading.value = true
  errorMessage.value = ''

  try {
    const [customerRecords, productRecords] = await Promise.all([
      loadAllPages('/organization/customers'),
      loadAllPages('/organization/products'),
    ])

    customers.value = customerRecords.filter(
      customer => customer.status === 'active'
    )

    products.value = productRecords.filter(
      product => product.status === 'active'
    )
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message ||
      'Unable to load customers and products.'
  } finally {
    loading.value = false
  }
}

function addItem() {
  items.value.push({ product_id: '', quantity: 1 })
}

function removeItem(index) {
  if (items.value.length > 1) {
    items.value.splice(index, 1)
  }
}

function getProduct(productId) {
  return products.value.find(
    product => Number(product.id) === Number(productId)
  )
}

function lineTotal(item) {
  const product = getProduct(item.product_id)

  if (!product) return 0

  return Number(product.price) * Number(item.quantity || 0)
}

const subtotal = computed(() =>
  items.value.reduce((total, item) => total + lineTotal(item), 0)
)

const discountAmount = computed(() =>
  Math.min(Math.max(Number(discount.value) || 0, 0), subtotal.value)
)

const taxableAmount = computed(() =>
  Math.max(subtotal.value - discountAmount.value, 0)
)

const tax = computed(() => taxableAmount.value * 0.10)

const total = computed(() => taxableAmount.value + tax.value)

function formatCurrency(value) {
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 2,
  }).format(value)
}

async function createOrder() {
  errorMessage.value = ''
  successMessage.value = ''

  if (!customerId.value) {
    errorMessage.value = 'Please select a customer.'
    return
  }

  if (!items.value.length || items.value.some(item =>
    !item.product_id || Number(item.quantity) < 1
  )) {
    errorMessage.value = 'Please select a product and valid quantity for every row.'
    return
  }

  const selectedProductIds = items.value.map(item =>
    Number(item.product_id)
  )

  if (new Set(selectedProductIds).size !== selectedProductIds.length) {
    errorMessage.value = 'Please select each product only once.'
    return
  }

  if (Number(discount.value) < 0 || Number(discount.value) > subtotal.value) {
    errorMessage.value = 'Discount cannot exceed the subtotal.'
    return
  }

  submitting.value = true

  try {
    const payload = {
      customer_id: Number(customerId.value),
      order_date: orderDate.value,
      priority: priority.value,
      discount: Number(discount.value) || 0,
      items: items.value.map(item => ({
        product_id: Number(item.product_id),
        quantity: Number(item.quantity),
      })),
    }

    const response = await api.post('/organization/orders', payload)
    
    if (initialNote.value.trim()) {
        await api.post(
            `/organization/orders/${response.data.data.id}/notes`,
            {
            note: initialNote.value.trim(),
            }
        )
      }

    successMessage.value =
      response.data.message || 'Order created successfully.'

    setTimeout(() => {
        router.push(`/orders`)
    }, 1000)
  } catch (error) {
    const errors = error.response?.data?.errors

    errorMessage.value = errors
      ? Object.values(errors).flat().join(' ')
      : error.response?.data?.message || 'Unable to create order.'
  } finally {
    submitting.value = false
  }
}

onMounted(loadFormData)
</script>

<template>
  <div class="space-y-6">
    <div>
      <button
        type="button"
        class="mb-3 text-sm text-gray-500 hover:text-gray-800"
        @click="router.push('/dashboard')"
      >
        ← Back to Dashboard
      </button>

      <h1 class="text-2xl font-bold text-gray-900">Create Order</h1>
      <p class="mt-1 text-sm text-gray-500">
        Select a customer and add products to create a new order.
      </p>
    </div>

    <div
      v-if="errorMessage"
      class="rounded-lg bg-red-50 p-4 text-sm text-red-700"
    >
      {{ errorMessage }}
    </div>

    <div
      v-if="successMessage"
      class="rounded-lg bg-green-50 p-4 text-sm text-green-700"
    >
      {{ successMessage }}
    </div>

    <div v-if="loading" class="rounded-xl bg-white p-8 text-center shadow-sm">
      Loading customers and products...
    </div>

    <form v-else @submit.prevent="createOrder" class="space-y-6">
      <!-- Order details -->
      <section class="rounded-xl bg-white p-6 shadow-sm">
        <h2 class="mb-5 text-lg font-semibold text-gray-900">
          Order Details
        </h2>

        <div class="grid gap-5 md:grid-cols-3">
          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700">
              Customer *
            </label>

            <select
              v-model="customerId"
              required
              class="w-full rounded-lg border border-gray-300 px-3 py-2.5"
            >
              <option value="">Select customer</option>
              <option
                v-for="customer in customers"
                :key="customer.id"
                :value="customer.id"
              >
                {{ customer.name }}
              </option>
            </select>

            <p v-if="customers.length === 0" class="mt-1 text-xs text-gray-500">
              No active customers found.
            </p>
          </div>

          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700">
              Order Date *
            </label>

            <input
              v-model="orderDate"
              type="date"
              required
              class="w-full rounded-lg border border-gray-300 px-3 py-2.5"
            />
          </div>

          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700">
              Priority
            </label>

            <select
              v-model="priority"
              class="w-full rounded-lg border border-gray-300 px-3 py-2.5"
            >
              <option value="low">Low</option>
              <option value="normal">Normal</option>
              <option value="high">High</option>
              <option value="urgent">Urgent</option>
            </select>
          </div>
        </div>
      </section>

      <!-- Products -->
      <section class="rounded-xl bg-white p-6 shadow-sm">
        <div class="mb-5 flex items-center justify-between">
          <div>
            <h2 class="text-lg font-semibold text-gray-900">Order Items</h2>
            <p class="mt-1 text-sm text-gray-500">
              Add one or more products to this order.
            </p>
          </div>

          <button
            type="button"
            @click="addItem"
            class="rounded-lg bg-indigo-50 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-100"
          >
            + Add Product
          </button>
        </div>

        <div
          v-for="(item, index) in items"
          :key="index"
          class="mb-4 grid items-end gap-4 border-b border-gray-100 pb-4 md:grid-cols-12"
        >
          <div class="md:col-span-5">
            <label class="mb-2 block text-sm font-medium text-gray-700">
              Product *
            </label>

            <select
              v-model="item.product_id"
              required
              class="w-full rounded-lg border border-gray-300 px-3 py-2.5"
            >
              <option value="">Select product</option>
              <option
                v-for="product in products"
                :key="product.id"
                :value="product.id"
                :disabled="items.some((other, otherIndex) =>
                  otherIndex !== index &&
                  Number(other.product_id) === Number(product.id)
                )"
              >
                {{ product.name }} ({{ product.sku }})
              </option>
            </select>
          </div>

          <div class="md:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700">
              Quantity *
            </label>

            <input
              v-model.number="item.quantity"
              type="number"
              min="1"
              required
              class="w-full rounded-lg border border-gray-300 px-3 py-2.5"
            />
          </div>

          <div class="md:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700">
              Unit Price
            </label>

            <div class="rounded-lg bg-gray-50 px-3 py-2.5 text-sm">
              {{ formatCurrency(getProduct(item.product_id)?.price ?? 0) }}
            </div>
          </div>

          <div class="md:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700">
              Line Total
            </label>

            <div class="rounded-lg bg-gray-50 px-3 py-2.5 text-sm font-semibold">
              {{ formatCurrency(lineTotal(item)) }}
            </div>
          </div>

          <div class="text-right md:col-span-1">
            <button
              type="button"
              @click="removeItem(index)"
              :disabled="items.length === 1"
              class="rounded-lg px-3 py-2 text-red-600 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-30"
              title="Remove product"
            >
              ✕
            </button>
          </div>
        </div>

        <p v-if="products.length === 0" class="text-sm text-gray-500">
          No active products found.
        </p>
      </section>

      <!-- Order summary -->
      <section class="rounded-xl bg-white p-6 shadow-sm">
        <h2 class="mb-5 text-lg font-semibold text-gray-900">
          Order Summary
        </h2>

        <div class="ml-auto max-w-sm space-y-4">
          <div class="flex justify-between text-sm">
            <span class="text-gray-500">Subtotal</span>
            <span class="font-medium">{{ formatCurrency(subtotal) }}</span>
          </div>

          <div>
            <label class="mb-2 block text-sm font-medium text-gray-700">
              Discount (₹)
            </label>
            <input
              v-model.number="discount"
              type="number"
              min="0"
              :max="subtotal"
              step="0.01"
              class="w-full rounded-lg border border-gray-300 px-3 py-2.5"
            />
          </div>

          <div class="flex justify-between text-sm">
            <span class="text-gray-500">Tax (10%)</span>
            <span class="font-medium">{{ formatCurrency(tax) }}</span>
          </div>

          <div class="flex justify-between border-t border-gray-200 pt-4">
            <span class="text-base font-semibold text-gray-900">
              Total Amount
            </span>
            <span class="text-xl font-bold text-indigo-700">
              {{ formatCurrency(total) }}
            </span>
          </div>
        </div>
      </section>

      <div class="mt-5">
        <label class="mb-2 block text-sm font-medium text-gray-700">
            Order Note (Optional)
        </label>

        <textarea
            v-model="initialNote"
            rows="3"
            maxlength="5000"
            placeholder="Add any initial instructions or notes for this order..."
            class="w-full rounded-lg border border-gray-300 px-3 py-2.5"
        ></textarea>
        </div>

      <!-- Actions -->
      <div class="flex justify-end gap-3">
        <button
          type="button"
          @click="router.push('/dashboard')"
          class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
        >
          Cancel
        </button>

        <button
          type="submit"
          :disabled="submitting || !customers.length || !products.length"
          class="rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
        >
          {{ submitting ? 'Creating Order...' : 'Create Order' }}
        </button>
      </div>
    </form>
  </div>
</template>
