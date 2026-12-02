<template>
  <div>
    <catch-table :columns="columns" :api="api" :search-form="searchForm" :operation="false">
      <template #source_type="scope">
        <el-tag size="small">{{ scope.row.source_type }}</el-tag>
      </template>
      <template #status="scope">
        <el-tag :type="statusType(scope.row.status)" size="small">{{ scope.row.status }}</el-tag>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
const api = 'credits/lots'

const columns = [
  { label: '批次号', prop: 'lot_no', width: 210 },
  { label: '钱包', prop: 'wallet_id', width: 270 },
  { label: '租户', prop: 'tenant_id', width: 270 },
  { label: '产品', prop: 'product_id', width: 270 },
  { label: '来源类型', prop: 'source_type', slot: 'source_type', width: 140 },
  { label: '发放积分', prop: 'granted_credits', width: 110 },
  { label: '剩余积分', prop: 'remaining_credits', width: 110 },
  { label: '冻结积分', prop: 'frozen_credits', width: 110 },
  { label: '生效时间', prop: 'effective_at', width: 190 },
  { label: '过期时间', prop: 'expires_at', width: 190 },
  { label: '状态', prop: 'status', slot: 'status', width: 110 }
]

const searchForm = [
  { type: 'input', label: '钱包 ID', name: 'wallet_id' },
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '产品 ID', name: 'product_id' },
  {
    type: 'select',
    label: '来源类型',
    name: 'source_type',
    options: [
      { label: 'RECHARGE', value: 'RECHARGE' },
      { label: 'SUBSCRIPTION', value: 'SUBSCRIPTION' },
      { label: 'GIFT', value: 'GIFT' },
      { label: 'REFUND', value: 'REFUND' },
      { label: 'ADJUSTMENT', value: 'ADJUSTMENT' }
    ]
  },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: [
      { label: 'PENDING', value: 'PENDING' },
      { label: 'ACTIVE', value: 'ACTIVE' },
      { label: 'DEPLETED', value: 'DEPLETED' },
      { label: 'EXPIRED', value: 'EXPIRED' },
      { label: 'REVOKED', value: 'REVOKED' }
    ]
  }
]

const statusType = (status: string) => {
  if (status === 'ACTIVE') return 'success'
  if (status === 'PENDING') return 'warning'
  if (status === 'EXPIRED' || status === 'REVOKED') return 'danger'
  return 'info'
}
</script>
