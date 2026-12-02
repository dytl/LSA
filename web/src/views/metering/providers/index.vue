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
      <template #status="scope">
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="primary" @click="editProvider(scope.row)">编辑</el-button>
        <el-button link type="danger" @click="removeProvider(scope.row)">删除</el-button>
      </template>
      <template #dialog="row">
        <ProviderForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import { ref } from 'vue'
import ProviderForm from './form/create.vue'

const api = 'ai-providers'
const tableRef = ref()

const columns = [
  { label: '供应商编码', prop: 'provider_code', width: 180 },
  { label: '供应商名称', prop: 'provider_name', 'min-width': 180 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 140, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '供应商编码', name: 'provider_code' },
  { type: 'input', label: '供应商名称', name: 'provider_name' },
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

const editProvider = (row: Record<string, any>) => {
  tableRef.value?.openDialog(row, '编辑供应商')
}

const removeProvider = (row: Record<string, any>) => {
  tableRef.value?.del(api, row.ulid)
}
</script>
