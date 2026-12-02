<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      :operation="false"
    >
      <template #operation>
        <el-button type="warning" plain @click="expireScan">超时扫描</el-button>
      </template>
      <template #status="scope">
        <el-tag :type="statusType(scope.row.status)" size="small">{{ statusLabel(scope.row.status) }}</el-tag>
      </template>
      <template #operate="scope">
        <el-button v-if="canRelease(scope.row.status)" link type="primary" @click="release(scope.row)">释放</el-button>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import { ElMessageBox } from 'element-plus'
import { ref } from 'vue'

const api = 'reservations'
const tableRef = ref()

const statusOptions = [
  { label: '预扣中', value: 'RESERVED' },
  { label: '待补扣', value: 'AWAITING_TOPUP' },
  { label: '已结算', value: 'SETTLED' },
  { label: '已释放', value: 'RELEASED' },
  { label: '已过期', value: 'EXPIRED' },
  { label: '待核查', value: 'REVIEW_REQUIRED' }
]

const statusLabels: Record<string, string> = Object.fromEntries(
  statusOptions.map(item => [item.value, item.label] as [string, string])
)

const statusLabel = (status: string) => statusLabels[status] || status

const statusType = (status: string) => {
  if (status === 'SETTLED') return 'success'
  if (status === 'REVIEW_REQUIRED') return 'danger'
  if (status === 'RELEASED' || status === 'EXPIRED') return 'info'
  return 'warning'
}

const canRelease = (status: string) => ['RESERVED', 'AWAITING_TOPUP', 'REVIEW_REQUIRED'].includes(status)

const columns = [
  { label: '预扣单号', prop: 'reservation_no', width: 210 },
  { label: '请求 ID', prop: 'request_id', width: 200 },
  { label: '租户', prop: 'tenant_id', width: 270 },
  { label: '产品', prop: 'product_id', width: 270 },
  { label: '预估积分', prop: 'estimated_credits', width: 110 },
  { label: '已预扣积分', prop: 'reserved_credits', width: 120 },
  { label: '状态', prop: 'status', slot: 'status', width: 110 },
  { label: '过期时间', prop: 'expires_at', width: 190 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 100, update: false, destroy: false }
]

const searchForm = [
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: statusOptions
  },
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '产品 ID', name: 'product_id' },
  { type: 'input', label: '请求 ID', name: 'request_id' }
]

const expireScan = () => {
  ElMessageBox.confirm('将把已超时的预扣标记为待核查，确定执行吗？', '提示', { type: 'warning' }).then(() => {
    http.post(`${api}/expire-scan`).then(r => {
      Message.success(`已标记 ${r.data.data?.marked ?? 0} 条待核查预扣`)
      tableRef.value?.reset()
    })
  })
}

const release = (row: Record<string, any>) => {
  ElMessageBox.confirm(`确定释放预扣 ${row.reservation_no} 吗？`, '提示', { type: 'warning' }).then(() => {
    http.post(`${api}/${row.ulid}/release`).then(r => {
      Message.success(r.data.message)
      tableRef.value?.reset()
    })
  })
}
</script>
