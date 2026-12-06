
<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '../services/api'

const route = useRoute()
const router = useRouter()

const order = ref(null)
const customers = ref([])
const products = ref([])

const loading = ref(true)
const submitting = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const customerId = ref('')
const orderDate = ref('')
const priority = ref('normal')
const discount = ref(0)

const items = ref([])

const isEditable = computed(() =>
  ['draft', 'pending'].includes(order.value?.status)
)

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
}

async function loadOrder() {
  const response = await api.get(`/organization/orders/${route.params.id}`)
  order.value = response.data.data

  customerId.value = order.value.customer_id
  orderDate.value = String(order.value.order_date).slice(0, 10)
  priority.value = order.value.priority
  discount.value = Number(order.value.discount || 0)

  items.value = (order.value.items ?? []).map(item => ({
    product_id: item.product_id,
    quantity: Number(item.quantity),
  }))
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

const tax = computed(() =>
  (subtotal.value - discountAmount.value) *
  Number(order.value?.tax_rate ?? 10) / 100
)

const total = computed(() =>
  subtotal.value - discountAmount.value + tax.value
)

function addItem() {
  items.value.push({
    product_id: '',
    quantity: 1,
  })
}

function removeItem(index) {
  if (items.value.length > 1) {
    items.value.splice(index, 1)
  }
}

function formatCurrency(value) {
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 2,
  }).format(Number(value || 0))
}

async function updateOrder() {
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

  const productIds = items.value.map(item => Number(item.product_id))

  if (new Set(productIds).size !== productIds.length) {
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
      version: order.value.version,
      items: items.value.map(item => ({
        product_id: Number(item.product_id),
        quantity: Number(item.quantity),
      })),
    }

    await api.put(`/organization/orders/${route.params.id}`, payload)

    successMessage.value = 'Order updated successfully.'

    setTimeout(() => {
      router.push(`/orders/${route.params.id}`)
    }, 800)
  } catch (error) {
    const errors = error.response?.data?.errors

    errorMessage.value = errors
      ? Object.values(errors).flat().join(' ')
      : error.response?.data?.message || 'Unable to update order.'
  } finally {
    submitting.value = false
  }
}

onMounted(async () => {
  loading.value = true
  errorMessage.value = ''

  try {
    await loadFormData()
    await loadOrder()

    if (!isEditable.value) {
      errorMessage.value =
        'This order can no longer be edited because it is not in draft or pending status.'
    }
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load order information.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex items-center gap-3">
      <button
        @click="router.push(`/orders/${route.params.id}`)"
        class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50"
      >
        ← Back to Order
      </button>

      <div>
        <h1 class="text-2xl font-bold text-gray-900">Edit Order</h1>
        <p class="text-sm text-gray-500">
          Update customer, products and order information.
        </p>
      </div>
    </div>

    <div v-if="loading" class="rounded-xl border bg-white p-8 text-center text-gray-500">
      Loading order...
    </div>

    <div
      v-else-if="errorMessage && !order"
      class="rounded-xl border border-red-200 bg-red-50 p-5 text-red-700"
    >
      {{ errorMessage }}
    </div>

    <template v-else-if="order">
      <div class="rounded-xl border border-gray-200 bg-white p-6">
        <div class="flex flex-wrap justify-between gap-3">
          <div>
            <p class="text-sm text-gray-500">Order Number</p>
            <h2 class="text-xl font-bold">{{ order.order_number }}</h2>
          </div>

          <span class="rounded-full bg-blue-50 px-3 py-1 text-sm font-medium text-blue-700">
            {{ order.status }}
          </span>
        </div>
      </div>

      <div v-if="errorMessage" class="rounded-lg bg-red-50 p-4 text-sm text-red-700">
        {{ errorMessage }}
      </div>

      <div
        v-if="!isEditable"
        class="rounded-xl border border-gray-200 bg-white p-6 text-gray-600"
      >
        This order is read-only. Only draft and pending orders can have their
        customer, date, discount and products edited.
      </div>

      <form
        v-else
        @submit.prevent="updateOrder"
        class="space-y-6"
      >
        <div class="rounded-xl border border-gray-200 bg-white p-6">
          <h3 class="text-lg font-semibold">Order Information</h3>

          <div class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div>
              <label class="mb-2 block text-sm font-medium">Customer</label>
              <select
                v-model="customerId"
                class="w-full rounded-lg border border-gray-300 px-3 py-2"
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
            </div>

            <div>
              <label class="mb-2 block text-sm font-medium">Order Date</label>
              <input
                v-model="orderDate"
                type="date"
                class="w-full rounded-lg border border-gray-300 px-3 py-2"
              />
            </div>

            <div>
              <label class="mb-2 block text-sm font-medium">Priority</label>
              <select
                v-model="priority"
                class="w-full rounded-lg border border-gray-300 px-3 py-2"
              >
                <option value="low">Low</option>
                <option value="normal">Normal</option>
                <option value="high">High</option>
                <option value="urgent">Urgent</option>
              </select>
            </div>

            <div>
              <label class="mb-2 block text-sm font-medium">Discount</label>
              <input
                v-model.number="discount"
                type="number"
                min="0"
                step="0.01"
                class="w-full rounded-lg border border-gray-300 px-3 py-2"
              />
            </div>
          </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-6">
          <div class="flex items-center justify-between">
            <h3 class="text-lg font-semibold">Order Items</h3>

            <button
              type="button"
              @click="addItem"
              class="rounded-lg bg-blue-50 px-3 py-2 text-sm font-medium text-blue-700 hover:bg-blue-100"
            >
              + Add Product
            </button>
          </div>

          <div
            v-for="(item, index) in items"
            :key="index"
            class="mt-5 grid grid-cols-1 items-end gap-3 border-b border-gray-100 pb-5 sm:grid-cols-4"
          >
            <div class="sm:col-span-2">
              <label class="mb-2 block text-sm font-medium">Product</label>
              <select
                v-model="item.product_id"
                class="w-full rounded-lg border border-gray-300 px-3 py-2"
              >
                <option value="">Select product</option>
                <option
                  v-for="product in products"
                  :key="product.id"
                  :value="product.id"
                >
                  {{ product.name }} — {{ formatCurrency(product.price) }}
                </option>
              </select>
            </div>

            <div>
              <label class="mb-2 block text-sm font-medium">Quantity</label>
              <input
                v-model.number="item.quantity"
                type="number"
                min="1"
                class="w-full rounded-lg border border-gray-300 px-3 py-2"
              />
            </div>

            <div class="flex items-center justify-between gap-2">
              <span class="text-sm font-semibold">
                {{ formatCurrency(lineTotal(item)) }}
              </span>

              <button
                type="button"
                @click="removeItem(index)"
                :disabled="items.length === 1"
                class="text-sm font-medium text-red-600 disabled:opacity-30"
              >
                Remove
              </button>
            </div>
          </div>

          <div class="mt-6 ml-auto max-w-sm space-y-3 text-sm">
            <div class="flex justify-between">
              <span class="text-gray-500">Subtotal</span>
              <span>{{ formatCurrency(subtotal) }}</span>
            </div>

            <div class="flex justify-between">
              <span class="text-gray-500">Discount</span>
              <span>- {{ formatCurrency(discountAmount) }}</span>
            </div>

            <div class="flex justify-between">
              <span class="text-gray-500">Tax ({{ order.tax_rate }}%)</span>
              <span>{{ formatCurrency(tax) }}</span>
            </div>

            <div class="flex justify-between border-t pt-3 text-base font-bold">
              <span>Total</span>
              <span>{{ formatCurrency(total) }}</span>
            </div>
          </div>
        </div>

        <div class="flex justify-end gap-3">
          <button
            type="button"
            @click="router.push(`/orders/${route.params.id}`)"
            class="rounded-lg border border-gray-300 px-5 py-2 text-sm hover:bg-gray-50"
          >
            Cancel
          </button>

          <button
            type="submit"
            :disabled="submitting"
            class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
          >
            {{ submitting ? 'Saving...' : 'Save Changes' }}
          </button>
        </div>

        <p v-if="successMessage" class="text-right text-sm text-green-600">
          {{ successMessage }}
        </p>
      </form>
    </template>
  </div>
</template>
