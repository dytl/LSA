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
      <template #product="scope">
        <div v-if="scope.row.product">
          <div>{{ scope.row.product.product_name }}</div>
          <el-text type="info" size="small">{{ scope.row.product.product_code }}</el-text>
        </div>
        <span v-else>-</span>
      </template>
      <template #tenant="scope">
        <div v-if="scope.row.tenant">
          <div>{{ scope.row.tenant.tenant_name }}</div>
          <el-text type="info" size="small">{{ scope.row.tenant.tenant_code }}</el-text>
        </div>
        <span v-else>-</span>
      </template>
      <template #status="scope">
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="danger" @click="remove(scope.row)">删除</el-button>
      </template>
      <template #dialog>
        <ProductTenantForm :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import { ElMessageBox } from 'element-plus'
import { ref } from 'vue'
import ProductTenantForm from './form/create.vue'

const api = 'product-tenants'
const tableRef = ref()

const columns = [
  { label: '产品', prop: 'product_id', slot: 'product', 'min-width': 180 },
  { label: '租户', prop: 'tenant_id', slot: 'tenant', 'min-width': 180 },
  { label: '外部租户 ID', prop: 'external_tenant_id', 'min-width': 160 },
  { label: '外部租户编码', prop: 'external_tenant_code', 'min-width': 150 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 100, update: false, destroy: false }
]

const remove = (row: any) => {
  ElMessageBox.confirm('确定删除该产品租户映射吗？', '提示', { type: 'warning' }).then(() => {
    http.delete(`${api}/${row.ulid}`).then(r => {
      Message.success(r.data.message)
      tableRef.value?.reset()
    })
  })
}

const searchForm = [
  { type: 'input', label: '产品 ID', name: 'product_id' },
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '外部租户 ID', name: 'external_tenant_id' },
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
