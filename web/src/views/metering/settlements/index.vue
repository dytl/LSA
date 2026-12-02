<template>
  <div>
    <catch-table
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      :operation="false"
    >
      <template #status="scope">
        <el-tag :type="statusType(scope.row.status)" size="small">{{ statusLabel(scope.row.status) }}</el-tag>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
const api = 'settlements'

const statusOptions = [
  { label: '已结算', value: 'SETTLED' },
  { label: '已冲正', value: 'REVERSED' },
  { label: '部分冲正', value: 'PARTIALLY_REVERSED' }
]

const statusLabels: Record<string, string> = Object.fromEntries(
  statusOptions.map(item => [item.value, item.label] as [string, string])
)

const statusLabel = (status: string) => statusLabels[status] || status

const statusType = (status: string) => {
  if (status === 'SETTLED') return 'success'
  if (status === 'REVERSED') return 'danger'
  if (status === 'PARTIALLY_REVERSED') return 'warning'
  return 'info'
}

const columns = [
  { label: '结算单号', prop: 'settlement_no', width: 200 },
  { label: '预扣 ID', prop: 'reservation_id', width: 270 },
  { label: '租户', prop: 'tenant_id', width: 270 },
  { label: '产品', prop: 'product_id', width: 270 },
  { label: '用量事件数', prop: 'usage_event_count', width: 110 },
  { label: '预扣积分', prop: 'total_reserved_credits', width: 110 },
  { label: '实扣积分', prop: 'actual_credits', width: 110 },
  { label: '释放积分', prop: 'released_credits', width: 110 },
  { label: '模型成本', prop: 'model_cost_amount', width: 140 },
  { label: '币种', prop: 'currency', width: 80 },
  { label: '状态', prop: 'status', slot: 'status', width: 110 },
  { label: '结算时间', prop: 'settled_at', width: 190 },
  { label: '创建时间', prop: 'created_at', width: 190 }
]

const searchForm = [
  { type: 'input', label: '结算单号', name: 'settlement_no' },
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '产品 ID', name: 'product_id' },
  { type: 'input', label: '预扣 ID', name: 'reservation_id' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: statusOptions
  }
]
</script>
