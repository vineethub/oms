<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'

const products = ref([])
const loading = ref(false)
const saving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const showForm = ref(false)
const editingProduct = ref(null)
const selectedProduct = ref(null)
const productToDelete = ref(null)

const currentPage = ref(1)
const lastPage = ref(1)
const totalProducts = ref(0)

const emptyForm = () => ({
  name: '',
  sku: '',
  description: '',
  price: '',
  status: 'active',
})

const form = ref(emptyForm())

async function loadProducts(page = currentPage.value) {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get('/organization/products', {
      params: { page },
    })

    const paginator = response.data.data

    products.value = paginator.data ?? []
    currentPage.value = paginator.current_page
    lastPage.value = paginator.last_page
    totalProducts.value = paginator.total
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load products.'
  } finally {
    loading.value = false
  }
}

function openCreateForm() {
  editingProduct.value = null
  form.value = emptyForm()
  showForm.value = true
  errorMessage.value = ''
}

function openEditForm(product) {
  editingProduct.value = product
  form.value = {
    name: product.name ?? '',
    sku: product.sku ?? '',
    description: product.description ?? '',
    price: product.price ?? '',
    status: product.status ?? 'active',
  }
  showForm.value = true
  errorMessage.value = ''
}

async function saveProduct() {
  errorMessage.value = ''

  if (!form.value.name.trim() || !form.value.sku.trim()) {
    errorMessage.value = 'Product name and SKU are required.'
    return
  }

  if (form.value.price === '' || Number(form.value.price) < 0 || !Number.isFinite(Number(form.value.price))) {
    errorMessage.value = 'Please enter a valid price greater than or equal to zero.'
    return
  }

  saving.value = true

  try {
    const payload = {
      name: form.value.name.trim(),
      sku: form.value.sku.trim(),
      description: form.value.description || null,
      price: Number(form.value.price),
      status: form.value.status,
    }

    if (editingProduct.value) {
      await api.put(
        `/organization/products/${editingProduct.value.id}`,
        payload,
      )
      successMessage.value = 'Product updated successfully.'
    } else {
      await api.post('/organization/products', payload)
      successMessage.value = 'Product created successfully.'
      currentPage.value = 1
    }

    showForm.value = false
    await loadProducts(currentPage.value)
  } catch (error) {
    const errors = error.response?.data?.errors
    errorMessage.value = errors
      ? Object.values(errors).flat().join(' ')
      : error.response?.data?.message || 'Unable to save product.'
  } finally {
    saving.value = false
  }
}

async function viewProduct(product) {
  errorMessage.value = ''

  try {
    const response = await api.get(
      `/organization/products/${product.id}`,
    )
    selectedProduct.value = response.data.data
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load product details.'
  }
}

async function deleteProduct() {
  if (!productToDelete.value) return

  errorMessage.value = ''

  try {
    await api.delete(
      `/organization/products/${productToDelete.value.id}`,
    )

    successMessage.value = 'Product deleted successfully.'
    productToDelete.value = null

    const page = products.value.length === 1 && currentPage.value > 1
      ? currentPage.value - 1
      : currentPage.value

    await loadProducts(page)
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to delete product.'
    productToDelete.value = null
  }
}

function changePage(page) {
  if (page >= 1 && page <= lastPage.value) {
    loadProducts(page)
  }
}

function closeForm() {
  showForm.value = false
  editingProduct.value = null
  form.value = emptyForm()
}

function formatPrice(price) {
  return Number(price || 0).toLocaleString('en-IN', {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 2,
  })
}

onMounted(() => loadProducts())
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <h1 class="text-2xl font-bold text-slate-800">Products</h1>
        <p class="mt-1 text-sm text-slate-500">
          Manage your organization's product catalogue.
        </p>
      </div>

      <button
        @click="openCreateForm"
        class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"
      >
        + Add Product
      </button>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5">
      <p class="text-sm text-slate-500">Total Products</p>
      <p class="mt-2 text-2xl font-bold text-slate-800">
        {{ totalProducts }}
      </p>
    </div>

    <div
      v-if="successMessage"
      class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700"
    >
      {{ successMessage }}
      <button @click="successMessage = ''" class="ml-2 font-semibold">×</button>
    </div>

    <div
      v-if="errorMessage"
      class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"
    >
      {{ errorMessage }}
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <div class="border-b border-slate-200 px-5 py-4">
        <h2 class="font-semibold text-slate-800">Product List</h2>
      </div>

      <div v-if="loading" class="p-10 text-center text-sm text-slate-500">
        Loading products...
      </div>

      <div v-else-if="products.length === 0" class="p-10 text-center text-sm text-slate-500">
        No products found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr>
              <th class="px-5 py-3">Product</th>
              <th class="px-5 py-3">SKU</th>
              <th class="px-5 py-3">Price</th>
              <th class="px-5 py-3">Status</th>
              <th class="px-5 py-3 text-right">Actions</th>
            </tr>
          </thead>

          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="product in products"
              :key="product.id"
              class="hover:bg-slate-50"
            >
              <td class="px-5 py-4 font-medium text-slate-800">
                {{ product.name }}
              </td>
              <td class="px-5 py-4 text-slate-600">
                {{ product.sku }}
              </td>
              <td class="px-5 py-4 text-slate-700">
                {{ formatPrice(product.price) }}
              </td>
              <td class="px-5 py-4">
                <span
                  :class="product.status === 'active'
                    ? 'bg-green-100 text-green-700'
                    : 'bg-slate-100 text-slate-600'"
                  class="rounded-full px-2.5 py-1 text-xs font-medium"
                >
                  {{ product.status || 'active' }}
                </span>
              </td>
              <td class="px-5 py-4">
                <div class="flex justify-end gap-3">
                  <button
                    @click="viewProduct(product)"
                    class="font-medium text-blue-600 hover:text-blue-800"
                  >
                    View
                  </button>
                  <button
                    @click="openEditForm(product)"
                    class="font-medium text-indigo-600 hover:text-indigo-800"
                  >
                    Edit
                  </button>
                  <button
                    @click="productToDelete = product"
                    class="font-medium text-red-600 hover:text-red-800"
                  >
                    Delete
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div
        v-if="!loading && totalProducts > 0"
        class="flex items-center justify-between border-t border-slate-200 px-5 py-4"
      >
        <p class="text-sm text-slate-500">
          Page {{ currentPage }} of {{ lastPage }} · {{ totalProducts }} products
        </p>

        <div class="flex gap-2">
          <button
            @click="changePage(currentPage - 1)"
            :disabled="currentPage === 1"
            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm disabled:cursor-not-allowed disabled:opacity-40"
          >
            Previous
          </button>
          <button
            @click="changePage(currentPage + 1)"
            :disabled="currentPage === lastPage"
            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm disabled:cursor-not-allowed disabled:opacity-40"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <!-- Create / Edit Form -->
    <div
      v-if="showForm"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
    >
      <div class="w-full max-w-xl rounded-xl bg-white p-6 shadow-xl">
        <div class="mb-5 flex items-center justify-between">
          <h2 class="text-lg font-bold text-slate-800">
            {{ editingProduct ? 'Edit Product' : 'Add Product' }}
          </h2>
          <button @click="closeForm" class="text-xl text-slate-400 hover:text-slate-700">
            ×
          </button>
        </div>

        <form @submit.prevent="saveProduct" class="space-y-4">
          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Name *</label>
            <input
              v-model="form.name"
              required
              maxlength="255"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
              placeholder="Product name"
            />
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">SKU *</label>
            <input
              v-model="form.sku"
              required
              maxlength="255"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
              placeholder="Unique product SKU"
            />
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Description</label>
            <textarea
              v-model="form.description"
              rows="3"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
              placeholder="Product description"
            ></textarea>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700">Price (₹) *</label>
              <input
                v-model="form.price"
                type="number"
                min="0"
                step="0.01"
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
                placeholder="0.00"
              />
            </div>

            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700">Status</label>
              <select
                v-model="form.status"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
              >
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
          </div>

          <div class="flex justify-end gap-3 pt-3">
            <button
              type="button"
              @click="closeForm"
              class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="saving"
              class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
            >
              {{ saving ? 'Saving...' : editingProduct ? 'Update Product' : 'Create Product' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Product Details -->
    <div
      v-if="selectedProduct"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
    >
      <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl">
        <div class="mb-5 flex items-center justify-between">
          <h2 class="text-lg font-bold text-slate-800">Product Details</h2>
          <button
            @click="selectedProduct = null"
            class="text-xl text-slate-400 hover:text-slate-700"
          >
            ×
          </button>
        </div>

        <dl class="space-y-4 text-sm">
          <div>
            <dt class="text-slate-500">Name</dt>
            <dd class="mt-1 font-medium text-slate-800">{{ selectedProduct.name }}</dd>
          </div>
          <div>
            <dt class="text-slate-500">SKU</dt>
            <dd class="mt-1 text-slate-800">{{ selectedProduct.sku }}</dd>
          </div>
          <div>
            <dt class="text-slate-500">Description</dt>
            <dd class="mt-1 text-slate-800">{{ selectedProduct.description || '—' }}</dd>
          </div>
          <div>
            <dt class="text-slate-500">Price</dt>
            <dd class="mt-1 text-slate-800">{{ formatPrice(selectedProduct.price) }}</dd>
          </div>
          <div>
            <dt class="text-slate-500">Status</dt>
            <dd class="mt-1 font-medium text-slate-800">{{ selectedProduct.status }}</dd>
          </div>
        </dl>

        <div class="mt-6 flex justify-end">
          <button
            @click="selectedProduct = null"
            class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-medium text-white"
          >
            Close
          </button>
        </div>
      </div>
    </div>

    <!-- Delete Confirmation -->
    <div
      v-if="productToDelete"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
    >
      <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
        <h2 class="text-lg font-bold text-slate-800">Delete Product?</h2>
        <p class="mt-2 text-sm text-slate-600">
          Are you sure you want to delete
          <strong>{{ productToDelete.name }}</strong>?
        </p>

        <div class="mt-6 flex justify-end gap-3">
          <button
            @click="productToDelete = null"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
          >
            Cancel
          </button>
          <button
            @click="deleteProduct"
            class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700"
          >
            Yes, Delete
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

