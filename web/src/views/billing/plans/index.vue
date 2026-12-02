<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      dialog-width="900px"
      destroy-confirm="确定删除该套餐吗"
    >
      <template #billing_cycle="scope">
        <el-tag type="info" size="small">{{ billingCycleLabel(scope.row.billing_cycle) }}</el-tag>
      </template>
      <template #status="scope">
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="primary" @click="editPlan(scope.row)">编辑</el-button>
        <el-button link type="danger" @click="removePlan(scope.row)">删除</el-button>
      </template>
      <template #dialog="row">
        <PlanForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import { ref } from 'vue'
import PlanForm from './form/create.vue'

const api = 'plans'
const tableRef = ref()

const columns = [
  { label: '套餐编码', prop: 'plan_code', width: 170 },
  { label: '套餐名称', prop: 'plan_name', 'min-width': 170 },
  { label: '套餐类型', prop: 'plan_type', width: 120 },
  { label: '计费周期', prop: 'billing_cycle', slot: 'billing_cycle', width: 110 },
  { label: '排序', prop: 'sort_order', width: 80 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 140, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '套餐编码', name: 'plan_code' },
  { type: 'input', label: '套餐名称', name: 'plan_name' },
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

const billingCycleLabel = (cycle: string) => {
  const labels: Record<string, string> = {
    month: '月付',
    year: '年付',
    lifetime: '永久'
  }

  return labels[cycle] || cycle || '-'
}

const editPlan = (row: Record<string, any>) => {
  tableRef.value?.openDialog(row, '编辑套餐')
}

const removePlan = (row: Record<string, any>) => {
  tableRef.value?.del(api, row.ulid)
}
</script>
