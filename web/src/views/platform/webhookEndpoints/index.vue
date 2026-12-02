<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      dialog-width="560px"
    >
      <template #event_types="scope">
        <el-tag v-for="type in scope.row.event_types" :key="type" size="small" class="mr-1 mb-1">
          {{ type }}
        </el-tag>
      </template>
      <template #status="scope">
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="primary" @click="rotateSecret(scope.row)">轮换密钥</el-button>
      </template>
      <template #dialog="row">
        <WebhookEndpointForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import { ElMessageBox } from 'element-plus'
import { ref } from 'vue'
import WebhookEndpointForm from './form/create.vue'

const api = 'webhook-endpoints'
const tableRef = ref()

const columns = [
  { label: '产品', prop: 'product_id', width: 270 },
  { label: '回调地址', prop: 'endpoint_url', 'min-width': 220 },
  { label: '订阅事件', prop: 'event_types', slot: 'event_types', 'min-width': 220 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 160 }
]

const searchForm = [
  { type: 'input', label: '产品 ID', name: 'product_id' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: [
      { label: '启用', value: 1 },
      { label: '停用', value: 2 }
    ]
  }
]

const rotateSecret = (row: any) => {
  ElMessageBox.confirm('轮换后旧密钥立即失效，确定继续吗？', '提示', { type: 'warning' }).then(() => {
    http.put(`${api}/${row.ulid}`, { rotate_secret: true }).then(r => {
      ElMessageBox.alert(r.data.data.secret, '新签名密钥（仅展示一次）', {
        confirmButtonText: '已保存',
        customClass: 'message-box'
      })
      tableRef.value?.reset()
    })
  })
}
</script>
