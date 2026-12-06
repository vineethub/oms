<script setup>
defineProps({
  rows: {
    type: Number,
    default: 5,
  },
  variant: {
    type: String,
    default: 'table',
    validator: (v) => ['table', 'cards', 'detail'].includes(v),
  },
})
</script>

<template>
  <div v-if="variant === 'cards'" class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
    <div
      v-for="n in rows"
      :key="n"
      class="animate-pulse rounded-xl border border-slate-200 bg-white p-6"
    >
      <div class="h-4 w-1/3 rounded bg-slate-200" />
      <div class="mt-4 h-8 w-1/2 rounded bg-slate-200" />
      <div class="mt-3 h-3 w-1/4 rounded bg-slate-100" />
    </div>
  </div>

  <div v-else-if="variant === 'detail'" class="animate-pulse space-y-6">
    <div class="rounded-xl border border-slate-200 bg-white p-6">
      <div class="h-6 w-1/4 rounded bg-slate-200" />
      <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div v-for="n in 4" :key="n" class="h-14 rounded bg-slate-100" />
      </div>
    </div>
    <div class="rounded-xl border border-slate-200 bg-white p-6">
      <div class="h-5 w-1/5 rounded bg-slate-200" />
      <div class="mt-4 space-y-3">
        <div v-for="n in 3" :key="n" class="h-10 rounded bg-slate-100" />
      </div>
    </div>
  </div>

  <div v-else class="animate-pulse space-y-3 p-6">
    <div v-for="n in rows" :key="n" class="flex items-center gap-4">
      <div class="h-4 flex-1 rounded bg-slate-200" />
      <div class="h-4 w-24 rounded bg-slate-100" />
      <div class="h-4 w-20 rounded bg-slate-200" />
    </div>
  </div>
</template>

