<template>
  <div>
    <catch-table
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      :operation="false"
    >
      <template #billable="scope">
        <el-tag :type="scope.row.billable ? 'success' : 'info'" size="small">
          {{ scope.row.billable ? '是' : '否' }}
        </el-tag>
      </template>
      <template #status="scope">
        <el-tag :type="statusType(scope.row.status)" size="small">{{ statusLabel(scope.row.status) }}</el-tag>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
const api = 'usage-events'

const statusOptions = [
  { label: '已接收', value: 'RECEIVED' },
  { label: '已校验', value: 'VALIDATED' },
  { label: '已结算', value: 'SETTLED' },
  { label: '已拒绝', value: 'REJECTED' }
]

const statusLabels: Record<string, string> = Object.fromEntries(
  statusOptions.map(item => [item.value, item.label] as [string, string])
)

const statusLabel = (status: string) => statusLabels[status] || status

const statusType = (status: string) => {
  if (status === 'SETTLED') return 'success'
  if (status === 'REJECTED') return 'danger'
  if (status === 'VALIDATED') return 'warning'
  return 'info'
}

const columns = [
  { label: '用量单号', prop: 'event_no', width: 200 },
  { label: '预扣 ID', prop: 'reservation_id', width: 270 },
  { label: '租户', prop: 'tenant_id', width: 270 },
  { label: '产品', prop: 'product_id', width: 270 },
  { label: '模型编码', prop: 'model_code_snapshot', width: 160 },
  { label: '计费单位', prop: 'billing_unit', width: 100 },
  { label: '输入 Token', prop: 'input_tokens', width: 110 },
  { label: '输出 Token', prop: 'output_tokens', width: 110 },
  { label: '图片数', prop: 'image_count', width: 90 },
  { label: '视频秒数', prop: 'video_seconds', width: 110 },
  { label: '调用次数', prop: 'call_count', width: 90 },
  { label: '是否计费', prop: 'billable', slot: 'billable', width: 90 },
  { label: '状态', prop: 'status', slot: 'status', width: 100 },
  { label: '发生时间', prop: 'occurred_at', width: 190 },
  { label: '创建时间', prop: 'created_at', width: 190 }
]

const searchForm = [
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '产品 ID', name: 'product_id' },
  { type: 'input', label: '预扣 ID', name: 'reservation_id' },
  { type: 'input', label: '模型编码', name: 'model_code' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: statusOptions
  }
]
</script>
