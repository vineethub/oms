<script setup>
defineProps({
  from: { type: Number, default: 0 },
  to: { type: Number, default: 0 },
  total: { type: Number, default: 0 },
  currentPage: { type: Number, default: 1 },
  lastPage: { type: Number, default: 1 },
  itemLabel: { type: String, default: 'records' },
})

defineEmits(['change'])
</script>

<template>
  <div
    v-if="total > 0"
    class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-6 py-4"
  >
    <p class="text-sm text-slate-500">
      Showing {{ from }}–{{ to }} of {{ total }} {{ itemLabel }}
    </p>

    <div class="flex items-center gap-2">
      <button
        type="button"
        :disabled="currentPage <= 1"
        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
        @click="$emit('change', currentPage - 1)"
      >
        Previous
      </button>

      <span class="px-2 text-sm text-slate-600">
        Page {{ currentPage }} of {{ lastPage }}
      </span>

      <button
        type="button"
        :disabled="currentPage >= lastPage"
        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
        @click="$emit('change', currentPage + 1)"
      >
        Next
      </button>
    </div>
  </div>
</template>

