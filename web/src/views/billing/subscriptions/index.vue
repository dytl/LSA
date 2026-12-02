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
      <template #tenant="scope">
        <div v-if="scope.row.tenant">
          <div>{{ scope.row.tenant.tenant_name }}</div>
          <el-text type="info" size="small">{{ scope.row.tenant.tenant_code }}</el-text>
        </div>
        <span v-else>{{ scope.row.tenant_id }}</span>
      </template>
      <template #plan="scope">
        <div v-if="scope.row.plan">
          <div>{{ scope.row.plan.plan_name }}</div>
          <el-text type="info" size="small">{{ scope.row.plan.plan_code }}</el-text>
        </div>
        <span v-else>{{ scope.row.plan_id }}</span>
      </template>
      <template #status="scope">
        <el-tag :type="statusType(scope.row.status)" size="small">{{ statusLabel(scope.row.status) }}</el-tag>
      </template>
      <template #auto_renew="scope">
        <el-tag :type="scope.row.auto_renew === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.auto_renew === 1 ? '自动续费' : '手动续费' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="primary" @click="doAction(scope.row, 'activate')">激活</el-button>
        <el-button link type="primary" @click="doAction(scope.row, 'renew')">续费</el-button>
        <el-button link type="warning" @click="doAction(scope.row, 'pause')">暂停</el-button>
        <el-button link type="danger" @click="doAction(scope.row, 'cancel')">取消</el-button>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import { ElMessageBox } from 'element-plus'
import { ref } from 'vue'

const api = 'subscriptions'
const tableRef = ref()

const columns = [
  { label: '订阅单号', prop: 'subscription_no', width: 190 },
  { label: '租户', prop: 'tenant_id', slot: 'tenant', 'min-width': 180 },
  { label: '产品', prop: 'product_id', width: 270 },
  { label: '套餐', prop: 'plan_id', slot: 'plan', 'min-width': 170 },
  { label: '状态', prop: 'status', slot: 'status', width: 100 },
  { label: '开始时间', prop: 'starts_at', width: 190 },
  { label: '当前周期开始', prop: 'current_period_start', width: 190 },
  { label: '当前周期结束', prop: 'current_period_end', width: 190 },
  { label: '试用结束', prop: 'trial_ends_at', width: 190 },
  { label: '取消时间', prop: 'canceled_at', width: 190 },
  { label: '续费方式', prop: 'auto_renew', slot: 'auto_renew', width: 110 },
  { type: 'operate', label: '操作', width: 220, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '产品 ID', name: 'product_id' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: [
      { label: '待激活', value: 'PENDING' },
      { label: '生效中', value: 'ACTIVE' },
      { label: '已暂停', value: 'PAUSED' },
      { label: '已取消', value: 'CANCELED' },
      { label: '已过期', value: 'EXPIRED' }
    ]
  }
]

const statusLabel = (status: string) => {
  const labels: Record<string, string> = {
    PENDING: '待激活',
    ACTIVE: '生效中',
    PAUSED: '已暂停',
    CANCELED: '已取消',
    EXPIRED: '已过期'
  }

  return labels[status] || status || '-'
}

const statusType = (status: string) => {
  if (status === 'ACTIVE') return 'success'
  if (status === 'PAUSED') return 'warning'
  if (status === 'EXPIRED') return 'danger'
  return 'info'
}

const actionLabels: Record<string, string> = {
  activate: '激活',
  renew: '续费',
  pause: '暂停',
  cancel: '取消'
}

const actionConfirms: Record<string, string> = {
  activate: '确定激活该订阅吗？',
  renew: '确定续费该订阅吗？',
  pause: '确定暂停该订阅吗？',
  cancel: '取消后该订阅将不可用，确定继续吗？'
}

const doAction = (row: Record<string, any>, action: string) => {
  ElMessageBox.confirm(actionConfirms[action] || `确定${actionLabels[action]}该订阅吗？`, '提示', {
    type: 'warning'
  })
    .then(() => {
      http.post(`${api}/${row.ulid}/${action}`).then((r: any) => {
        Message.success(r.data.message)
        tableRef.value?.reset()
      })
    })
    .catch(() => {})
}
</script>
