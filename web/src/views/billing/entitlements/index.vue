<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      dialog-width="620px"
      destroy-confirm="确定删除该权益吗"
    >
      <template #entitlement_type="scope">
        <el-tag :type="typeTag(scope.row.entitlement_type)" size="small">
          {{ typeLabel(scope.row.entitlement_type) }}
        </el-tag>
      </template>
      <template #status="scope">
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="primary" @click="editEntitlement(scope.row)">编辑</el-button>
        <el-button link type="danger" @click="removeEntitlement(scope.row)">删除</el-button>
      </template>
      <template #dialog="row">
        <EntitlementForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import { ref } from 'vue'
import EntitlementForm from './form/create.vue'

const api = 'entitlements'
const tableRef = ref()

const columns = [
  { label: '权益编码', prop: 'entitlement_code', width: 180 },
  { label: '权益名称', prop: 'entitlement_name', 'min-width': 180 },
  { label: '权益类型', prop: 'entitlement_type', slot: 'entitlement_type', width: 110 },
  { label: '单位', prop: 'unit', width: 100 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 140, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '权益编码', name: 'entitlement_code' },
  { type: 'input', label: '权益名称', name: 'entitlement_name' },
  {
    type: 'select',
    label: '权益类型',
    name: 'entitlement_type',
    options: [
      { label: '布尔型', value: 'BOOLEAN' },
      { label: '配额型', value: 'QUOTA' },
      { label: '计量型', value: 'METERED' }
    ]
  },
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

const typeLabel = (type: string) => {
  const labels: Record<string, string> = {
    BOOLEAN: '布尔型',
    QUOTA: '配额型',
    METERED: '计量型'
  }

  return labels[type] || type || '-'
}

const typeTag = (type: string) => {
  if (type === 'BOOLEAN') return 'success'
  if (type === 'QUOTA') return 'warning'
  return 'info'
}

const editEntitlement = (row: Record<string, any>) => {
  tableRef.value?.openDialog(row, '编辑权益')
}

const removeEntitlement = (row: Record<string, any>) => {
  tableRef.value?.del(api, row.ulid)
}
</script>
