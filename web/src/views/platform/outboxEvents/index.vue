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
        <el-tag :type="scope.row.status === 'SENT' ? 'success' : scope.row.status === 'FAILED' ? 'danger' : 'warning'" size="small">
          {{ scope.row.status }}
        </el-tag>
      </template>
      <template #payload="scope">
        <el-text truncated class="max-w-[420px]">{{ JSON.stringify(scope.row.payload) }}</el-text>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
const api = 'outbox-events'

const columns = [
  { label: '事件类型', prop: 'event_type', width: 220 },
  { label: '聚合类型', prop: 'aggregate_type', width: 140 },
  { label: '聚合 ID', prop: 'aggregate_id', width: 270 },
  { label: '状态', prop: 'status', slot: 'status', width: 100 },
  { label: '重试次数', prop: 'retry_count', width: 100 },
  { label: '下次重试', prop: 'next_retry_at', width: 190 },
  { label: '已发送时间', prop: 'published_at', width: 190 },
  { label: '负载', prop: 'payload', slot: 'payload', 'min-width': 260 },
  { label: '创建时间', prop: 'created_at', width: 190 }
]

const searchForm = [
  { type: 'input', label: '事件类型', name: 'event_type' },
  { type: 'input', label: '聚合 ID', name: 'aggregate_id' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: [
      { label: '待发送', value: 'PENDING' },
      { label: '已发送', value: 'SENT' },
      { label: '失败', value: 'FAILED' }
    ]
  }
]
</script>
