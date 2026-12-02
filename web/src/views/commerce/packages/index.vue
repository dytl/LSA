<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      dialog-width="640px"
    >
      <template #validity_days="scope">
        <span v-if="scope.row.validity_days">{{ scope.row.validity_days }} 天</span>
        <span v-else class="text-slate-400">长期有效</span>
      </template>
      <template #effective_from="scope">{{ formatDateTime(scope.row.effective_from) }}</template>
      <template #effective_until="scope">{{ formatDateTime(scope.row.effective_until) }}</template>
      <template #status="scope">
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="primary" @click="editPackage(scope.row)">编辑</el-button>
        <el-button link type="danger" @click="removePackage(scope.row)">删除</el-button>
      </template>
      <template #dialog="row">
        <CreditPackageForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import { ref } from 'vue'
import CreditPackageForm from './form/create.vue'

const api = 'credit-packages'
const tableRef = ref()

const columns = [
  { label: '产品', prop: 'product_id', width: 270 },
  { label: '商品编码', prop: 'package_code', width: 180 },
  { label: '商品名称', prop: 'package_name', 'min-width': 160 },
  { label: '积分数量', prop: 'credits', width: 110 },
  { label: '价格（分）', prop: 'price_minor', width: 120 },
  { label: '币种', prop: 'currency', width: 90 },
  { label: '有效期', prop: 'validity_days', slot: 'validity_days', width: 110 },
  { label: '生效时间', prop: 'effective_from', slot: 'effective_from', width: 180 },
  { label: '失效时间', prop: 'effective_until', slot: 'effective_until', width: 180 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 130, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '产品 ID', name: 'product_id' },
  { type: 'input', label: '商品编码', name: 'package_code' },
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

const formatDateTime = (value?: string): string => {
  if (!value) return '-'

  return value.replace('T', ' ').slice(0, 19)
}

const editPackage = (row: Record<string, any>) => {
  tableRef.value?.openDialog(row, '编辑积分商品')
}

const removePackage = (row: Record<string, any>) => {
  tableRef.value?.del(api, row.ulid)
}
</script>
