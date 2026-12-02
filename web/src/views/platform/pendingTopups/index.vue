<template>
  <div class="pr-5 pb-5 pl-5 pt-5 bg-white dark:bg-regal-dark">
    <div class="flex flex-wrap items-center gap-3 mb-4">
      <el-input v-model="filters.product_id" placeholder="产品 ID" clearable class="!w-64" />
      <el-input v-model="filters.tenant_id" placeholder="租户 ID" clearable class="!w-64" />
      <el-button type="primary" :loading="loading" @click="load">查询</el-button>
      <el-button @click="reset">重置</el-button>
      <span class="text-sm text-slate-500">共 {{ items.length }} 条</span>
    </div>

    <el-table v-loading="loading" :data="items" border>
      <el-table-column prop="reservation_no" label="预扣单号" width="210" />
      <el-table-column prop="request_id" label="请求 ID" width="200" />
      <el-table-column prop="product_id" label="产品" width="270" />
      <el-table-column prop="tenant_id" label="租户" width="270" />
      <el-table-column prop="status" label="状态" width="150" />
      <el-table-column prop="reserved_credits" label="已预扣" width="110" />
      <el-table-column prop="actual_credits" label="实际消耗" width="110" />
      <el-table-column prop="required_additional_credits" label="待补扣" width="100" />
      <el-table-column prop="available_balance" label="可用余额" width="110" />
      <el-table-column prop="expires_at" label="过期时间" width="190" />
      <el-table-column prop="updated_at" label="更新时间" width="190" />
    </el-table>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import { onMounted, ref } from 'vue'

interface PendingTopup {
  reservation_id: string
  reservation_no: string
  request_id: string
  tenant_id: string
  product_id: string
  status: string
  reserved_credits: number
  topup_total_credits: number
  actual_credits: number | null
  required_additional_credits: number | null
  available_balance: number
  expires_at: string | null
  updated_at: string | null
}

const loading = ref(false)
const items = ref<PendingTopup[]>([])
const filters = ref({ product_id: '', tenant_id: '' })

const load = () => {
  loading.value = true
  http
    .get('pending-topups', {
      product_id: filters.value.product_id || undefined,
      tenant_id: filters.value.tenant_id || undefined
    })
    .then(r => {
      items.value = r.data.data?.items || []
    })
    .finally(() => {
      loading.value = false
    })
}

const reset = () => {
  filters.value = { product_id: '', tenant_id: '' }
  load()
}

onMounted(load)
</script>
