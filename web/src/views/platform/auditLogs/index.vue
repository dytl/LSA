<template>
  <div>
    <catch-table
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      :operation="false"
    >
      <template #changes="scope">
        <el-text truncated class="max-w-[420px]">{{ scope.row.changes ? JSON.stringify(scope.row.changes) : '-' }}</el-text>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
const api = 'audit-logs'

const columns = [
  { label: '操作动作', prop: 'action', width: 200 },
  { label: '操作者类型', prop: 'actor_type', width: 110 },
  { label: '操作者 ID', prop: 'actor_id', width: 120 },
  { label: '资源类型', prop: 'resource_type', width: 180 },
  { label: '资源 ID', prop: 'resource_id', width: 270 },
  { label: '租户', prop: 'tenant_id', width: 270 },
  { label: '产品', prop: 'product_id', width: 270 },
  { label: 'IP', prop: 'ip_address', width: 140 },
  { label: '变更内容', prop: 'changes', slot: 'changes', 'min-width': 240 },
  { label: '时间', prop: 'created_at', width: 190 }
]

const searchForm = [
  { type: 'input', label: '操作动作', name: 'action' },
  { type: 'input', label: '资源类型', name: 'resource_type' },
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '产品 ID', name: 'product_id' },
  {
    type: 'range',
    label: '时间范围',
    children: [
      { type: 'datetime', name: 'start_at', placeholder: '开始时间' },
      { type: 'datetime', name: 'end_at', placeholder: '结束时间' }
    ]
  }
]
</script>
