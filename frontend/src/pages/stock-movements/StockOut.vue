<script setup lang="ts">
import { computed, inject, nextTick, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import api from '@/api/client'
import type { PaginatedResponse, Product } from '@/types'

const addToast = inject<(msg: string, type: 'success' | 'error' | 'warning') => void>('addToast')
const search = ref('')
const products = ref<Product[]>([])
const selected = ref<Product | null>(null)
const quantity = ref<number | null>(null)
const salesReference = ref('')
const reason = ref('')
const searching = ref(false)
const saving = ref(false)
const searched = ref(false)
const releaseSection = ref<HTMLElement | null>(null)

onMounted(async () => {
  searching.value = true
  try {
    const { data } = await api.get<PaginatedResponse<Product>>('/products', {
      params: { stock_status: 'in', per_page: 100 },
    })
    products.value = data.data
  } catch {
    addToast?.('Could not load available products', 'error')
  } finally {
    searching.value = false
  }
})

const available = computed(() => selected.value?.quantity ?? 0)
const canSubmit = computed(() => selected.value && quantity.value !== null && Number.isInteger(quantity.value)
  && quantity.value > 0 && quantity.value <= available.value
  && salesReference.value.trim() && reason.value.trim() && !saving.value)

async function findProducts() {
  searching.value = true
  searched.value = false
  selected.value = null
  products.value = []
  try {
    const { data } = await api.get<PaginatedResponse<Product>>('/products', {
      params: { search: search.value.trim(), per_page: 20 },
    })
    products.value = data.data
    searched.value = true
  } catch {
    addToast?.('Could not load products', 'error')
  } finally {
    searching.value = false
  }
}

async function chooseProduct(product: Product) {
  try {
    const { data } = await api.get<{ data: Product }>(`/products/${product.id}`)
    selected.value = data.data
    quantity.value = null
    await nextTick()
    releaseSection.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  } catch {
    addToast?.('Could not load current stock', 'error')
  }
}

async function releaseStock() {
  if (!canSubmit.value || !selected.value) return
  saving.value = true
  try {
    await api.post(`/products/${selected.value.id}/adjust-stock`, {
      type: 'out',
      quantity: quantity.value,
      sales_order_reference: salesReference.value.trim(),
      reason: reason.value.trim(),
    })
    addToast?.('Stock release recorded', 'success')
    const { data } = await api.get<{ data: Product }>(`/products/${selected.value.id}`)
    selected.value = data.data
    quantity.value = null
    salesReference.value = ''
    reason.value = ''
  } catch (err: any) {
    addToast?.(err.response?.data?.message ?? 'Could not record stock release', 'error')
    if (selected.value) await chooseProduct(selected.value)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="max-w-3xl space-y-6">
    <div>
      <h2 class="text-2xl font-bold text-gray-900">Stock Out</h2>
      <p class="mt-1 text-sm text-gray-600">Record a manual release from the Calapan warehouse.</p>
    </div>

    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
      Enter a Sales document reference before releasing stock. This reference is not yet verified with the Sales module.
    </div>

    <section class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
      <h3 class="mb-3 font-semibold text-gray-900">1. Select product</h3>
      <p v-if="products.length" class="mb-3 text-sm text-gray-600">Available products are shown below. Search when you need a specific SKU.</p>
      <p v-else-if="!searching && !searched" class="mb-3 text-sm text-gray-500">No products currently have available stock.</p>
      <form class="flex gap-2" @submit.prevent="findProducts">
        <input v-model="search" aria-label="Search product by name or SKU" placeholder="Search name or SKU" class="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm" />
        <button type="submit" :disabled="searching" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{{ searching ? 'Searching...' : 'Search' }}</button>
      </form>
      <p v-if="searched && !products.length" class="mt-4 text-sm text-gray-500">No products found.</p>
      <div v-if="products.length" class="mt-4 max-h-[28rem] divide-y divide-gray-100 overflow-y-auto rounded-lg border border-gray-200">
        <button v-for="product in products" :key="product.id" type="button" class="flex min-h-14 w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm hover:bg-gray-50" :class="selected?.id === product.id ? 'bg-primary-50' : ''" @click="chooseProduct(product)">
          <span class="min-w-0 truncate"><strong>{{ product.name }}</strong><span class="ml-2 text-gray-500">{{ product.sku }}</span></span>
          <span class="flex shrink-0 items-center gap-3"><span class="text-gray-600">{{ product.quantity }} {{ product.unit }} available</span><span class="rounded-md bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white">Stock Out</span></span>
        </button>
      </div>
      <p v-if="searched && products.length === 20" class="mt-2 text-xs text-gray-500">Showing the first 20 results. Refine your search to find another product.</p>
    </section>

    <section v-if="selected" ref="releaseSection" class="scroll-mt-6 rounded-xl bg-white p-6 shadow-sm ring-2 ring-primary-200">
      <h3 class="font-semibold text-gray-900">2. Record release</h3>
      <p class="mt-1 text-sm text-gray-600">{{ selected.name }} · {{ available }} {{ selected.unit }} available</p>
      <form class="mt-5 space-y-4" @submit.prevent="releaseStock">
        <div>
          <label for="release-quantity" class="block text-sm font-medium text-gray-700">Quantity to release</label>
          <input id="release-quantity" v-model.number="quantity" type="number" min="1" :max="available" step="1" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
          <p v-if="quantity !== null && quantity > available" class="mt-1 text-sm text-danger-600">Only {{ available }} {{ selected.unit }} available.</p>
        </div>
        <div>
          <label for="sales-reference" class="block text-sm font-medium text-gray-700">Sales document reference</label>
          <input id="sales-reference" v-model="salesReference" type="text" maxlength="100" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
        </div>
        <div>
          <label for="release-reason" class="block text-sm font-medium text-gray-700">Reason</label>
          <textarea id="release-reason" v-model="reason" rows="2" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
        </div>
        <div class="flex items-center justify-between gap-4">
          <RouterLink :to="`/products/${selected.id}`" class="text-sm text-primary-700 hover:underline">View product history</RouterLink>
          <button type="submit" :disabled="!canSubmit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{{ saving ? 'Recording...' : 'Record Stock Out' }}</button>
        </div>
      </form>
    </section>
  </div>
</template>
