<template>
  <div>
    <catch-table
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      :operation="false"
    >
      <template #order_type="scope">
        <el-tag size="small" effect="plain">{{ orderTypeLabel(scope.row.order_type) }}</el-tag>
      </template>
      <template #status="scope">
        <el-tag :type="statusType(scope.row.status)" size="small">{{ statusLabel(scope.row.status) }}</el-tag>
      </template>
      <template #paid_at="scope">{{ formatDateTime(scope.row.paid_at) }}</template>
      <template #created_at="scope">{{ formatDateTime(scope.row.created_at) }}</template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
const api = 'orders'

const columns = [
  { label: '订单号', prop: 'order_no', width: 200 },
  { label: '类型', prop: 'order_type', slot: 'order_type', width: 110 },
  { label: '租户', prop: 'tenant_id', width: 270 },
  { label: '产品', prop: 'product_id', width: 270 },
  { label: '订单金额（分）', prop: 'total_amount_minor', width: 130 },
  { label: '优惠金额（分）', prop: 'discount_amount_minor', width: 130 },
  { label: '应付金额（分）', prop: 'payable_amount_minor', width: 130 },
  { label: '币种', prop: 'currency', width: 80 },
  { label: '状态', prop: 'status', slot: 'status', width: 120 },
  { label: '支付时间', prop: 'paid_at', slot: 'paid_at', width: 190 },
  { label: '创建时间', prop: 'created_at', slot: 'created_at', width: 190 }
]

const searchForm = [
  { type: 'input', label: '订单号', name: 'order_no' },
  {
    type: 'select',
    label: '订单类型',
    name: 'order_type',
    options: [
      { label: '新购', value: 'NEW' },
      { label: '续费', value: 'RENEW' },
      { label: '升级', value: 'UPGRADE' },
      { label: '充值', value: 'RECHARGE' }
    ]
  },
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '产品 ID', name: 'product_id' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: [
      { label: '待支付', value: 'PENDING_PAYMENT' },
      { label: '已支付', value: 'PAID' },
      { label: '已完成', value: 'FULFILLED' },
      { label: '已取消', value: 'CANCELLED' },
      { label: '已过期', value: 'EXPIRED' },
      { label: '退款中', value: 'REFUNDING' },
      { label: '部分退款', value: 'PARTIALLY_REFUNDED' },
      { label: '已退款', value: 'REFUNDED' }
    ]
  }
]

const orderTypeLabels: Record<string, string> = {
  NEW: '新购',
  RENEW: '续费',
  UPGRADE: '升级',
  RECHARGE: '充值'
}

const statusLabels: Record<string, string> = {
  PENDING_PAYMENT: '待支付',
  PAID: '已支付',
  FULFILLED: '已完成',
  CANCELLED: '已取消',
  EXPIRED: '已过期',
  REFUNDING: '退款中',
  PARTIALLY_REFUNDED: '部分退款',
  REFUNDED: '已退款'
}

const orderTypeLabel = (type: string) => orderTypeLabels[type] || type || '-'

const statusLabel = (status: string) => statusLabels[status] || status || '-'

const statusType = (status: string) => {
  if (status === 'PAID' || status === 'FULFILLED') return 'success'
  if (status === 'REFUNDING' || status === 'PARTIALLY_REFUNDED') return 'warning'
  if (status === 'REFUNDED') return 'danger'
  return 'info'
}

const formatDateTime = (value?: string): string => {
  if (!value) return '-'

  return value.replace('T', ' ').slice(0, 19)
}
</script>
