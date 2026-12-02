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
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
const api = 'lsa-users'

const columns = [
  { label: 'ULID', prop: 'ulid', width: 270 },
  { label: '用户名', prop: 'username', width: 160 },
  { label: '显示名称', prop: 'display_name', width: 160 },
  { label: '邮箱', prop: 'email', 'min-width': 200 },
  { label: '手机号', prop: 'phone', width: 140 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '最后登录', prop: 'last_login_at', width: 190 },
  { label: '创建时间', prop: 'created_at', width: 190 }
]

const searchForm = [
  { type: 'input', label: '用户名', name: 'username' },
  { type: 'input', label: '显示名称', name: 'display_name' },
  { type: 'input', label: '邮箱', name: 'email' },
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
</script>
