<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
    >
      <template #status="scope">
        <el-tag :type="statusType(scope.row.status)" size="small">{{ scope.row.status }}</el-tag>
      </template>
      <template #operate="scope">
        <el-button
          v-if="scope.row.status !== 'SUCCEEDED'"
          link
          type="primary"
          @click="retry(scope.row)"
        >
          重新投递
        </el-button>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import { ElMessageBox } from 'element-plus'
import { ref } from 'vue'

const api = 'webhook-deliveries'
const tableRef = ref()

const columns = [
  { label: '投递单号', prop: 'delivery_no', width: 210 },
  { label: '事件 ID', prop: 'event_id', width: 270 },
  { label: '端点 ID', prop: 'endpoint_id', width: 270 },
  { label: '状态', prop: 'status', slot: 'status', width: 110 },
  { label: '重试次数', prop: 'retry_count', width: 100 },
  { label: '响应码', prop: 'response_code', width: 100 },
  { label: '下次重试', prop: 'next_retry_at', width: 190 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 120, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '端点 ID', name: 'endpoint_id' },
  { type: 'input', label: '事件 ID', name: 'event_id' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: [
      { label: '待投递', value: 'PENDING' },
      { label: '成功', value: 'SUCCEEDED' },
      { label: '失败', value: 'FAILED' }
    ]
  }
]

const statusType = (status: string) => {
  if (status === 'SUCCEEDED') return 'success'
  if (status === 'FAILED') return 'danger'
  return 'warning'
}

const retry = (row: any) => {
  ElMessageBox.confirm('确定重新投递该事件吗？', '提示', { type: 'warning' }).then(() => {
    http.post(`${api}/${row.ulid}/retry`).then(r => {
      Message.success(r.data.message)
      tableRef.value?.reset()
    })
  })
}
</script>
