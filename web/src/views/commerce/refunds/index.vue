<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      :operation="false"
      dialog-width="560px"
    >
      <template #status="scope">
        <el-tag :type="statusType(scope.row.status)" size="small">{{ statusLabel(scope.row.status) }}</el-tag>
      </template>
      <template #refunded_at="scope">{{ formatDateTime(scope.row.refunded_at) }}</template>
      <template #created_at="scope">{{ formatDateTime(scope.row.created_at) }}</template>
      <template #operate="scope">
        <el-button link type="primary" @click="openRefund(scope.row)">发起退款</el-button>
      </template>
      <template #dialog="row">
        <RefundForm :order-id="row?.order_id" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import { ref } from 'vue'
import RefundForm from './form/create.vue'

const api = 'refunds'
const tableRef = ref()

const columns = [
  { label: '退款单号', prop: 'refund_no', width: 200 },
  { label: '订单', prop: 'order_id', width: 270 },
  { label: '支付交易', prop: 'payment_transaction_id', width: 270 },
  { label: '退款金额（分）', prop: 'amount_minor', width: 130 },
  { label: '退款原因', prop: 'reason', 'min-width': 160 },
  { label: '状态', prop: 'status', slot: 'status', width: 100 },
  { label: '回收积分', prop: 'credit_reversed', width: 110 },
  { label: '操作人类型', prop: 'operator_type', width: 110 },
  { label: '退款时间', prop: 'refunded_at', slot: 'refunded_at', width: 190 },
  { label: '创建时间', prop: 'created_at', slot: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 120, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '退款单号', name: 'refund_no' },
  { type: 'input', label: '订单 ID', name: 'order_id' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: [
      { label: '处理中', value: 'PENDING' },
      { label: '退款成功', value: 'SUCCEEDED' },
      { label: '退款失败', value: 'FAILED' }
    ]
  }
]

const statusLabels: Record<string, string> = {
  PENDING: '处理中',
  SUCCEEDED: '退款成功',
  FAILED: '退款失败'
}

const statusLabel = (status: string) => statusLabels[status] || status || '-'

const statusType = (status: string) => {
  if (status === 'SUCCEEDED') return 'success'
  if (status === 'FAILED') return 'danger'
  return 'warning'
}

const formatDateTime = (value?: string): string => {
  if (!value) return '-'

  return value.replace('T', ' ').slice(0, 19)
}

const openRefund = (row: Record<string, any>) => {
  tableRef.value?.openDialog(row, '发起退款')
}
</script>
