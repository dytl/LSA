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
        <el-button link type="danger" @click="remove(scope.row)">删除</el-button>
      </template>
      <template #dialog="row">
        <TenantForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import { ElMessageBox } from 'element-plus'
import { ref } from 'vue'
import TenantForm from './form/create.vue'

const api = 'tenants'
const tableRef = ref()

const columns = [
  { label: '租户编码', prop: 'tenant_code', width: 180 },
  { label: '租户名称', prop: 'tenant_name', 'min-width': 200 },
  { label: '租户类型', prop: 'tenant_type', width: 140 },
  { label: '联系人', prop: 'contact_name', width: 120 },
  { label: '联系电话', prop: 'contact_phone', width: 140 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 140, destroy: false }
]

const remove = (row: any) => {
  ElMessageBox.confirm('确定删除该租户吗？', '提示', { type: 'warning' }).then(() => {
    http.delete(`${api}/${row.ulid}`).then(r => {
      Message.success(r.data.message)
      tableRef.value?.reset()
    })
  })
}

const searchForm = [
  { type: 'input', label: '租户编码', name: 'tenant_code' },
  { type: 'input', label: '租户名称', name: 'tenant_name' },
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
