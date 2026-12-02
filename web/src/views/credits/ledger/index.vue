<template>
  <div>
    <catch-table :columns="columns" :api="api" :search-form="searchForm" :operation="false">
      <template #entry_type="scope">
        <el-tag size="small">{{ scope.row.entry_type }}</el-tag>
      </template>
      <template #business_type="scope">
        {{ scope.row.business_type || '-' }}
      </template>
      <template #business_id="scope">
        {{ scope.row.business_id || '-' }}
      </template>
      <template #idempotency_key="scope">
        <el-text truncated class="max-w-[260px]">{{ scope.row.idempotency_key }}</el-text>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
const api = 'credits/ledger'

const columns = [
  { label: '流水类型', prop: 'entry_type', slot: 'entry_type', width: 160 },
  { label: '变动积分', prop: 'balance_delta', width: 110 },
  { label: '冻结变动', prop: 'frozen_delta', width: 110 },
  { label: '余额', prop: 'balance_after', width: 110 },
  { label: '钱包', prop: 'wallet_id', width: 270 },
  { label: '业务类型', prop: 'business_type', slot: 'business_type', width: 140 },
  { label: '业务 ID', prop: 'business_id', slot: 'business_id', width: 270 },
  { label: '幂等键', prop: 'idempotency_key', slot: 'idempotency_key', 'min-width': 240 },
  { label: '创建时间', prop: 'created_at', width: 190 }
]

const searchForm = [
  { type: 'input', label: '钱包 ID', name: 'wallet_id' },
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '产品 ID', name: 'product_id' },
  {
    type: 'select',
    label: '流水类型',
    name: 'entry_type',
    options: [
      { label: 'CREDIT_GRANT', value: 'CREDIT_GRANT' },
      { label: 'RESERVE', value: 'RESERVE' },
      { label: 'TOPUP_RESERVE', value: 'TOPUP_RESERVE' },
      { label: 'CONSUME', value: 'CONSUME' },
      { label: 'RELEASE', value: 'RELEASE' },
      { label: 'EXPIRE', value: 'EXPIRE' },
      { label: 'REFUND_CREDIT', value: 'REFUND_CREDIT' },
      { label: 'REVERSAL', value: 'REVERSAL' },
      { label: 'ADJUSTMENT', value: 'ADJUSTMENT' }
    ]
  }
]
</script>
