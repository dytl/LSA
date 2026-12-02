<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      dialog-width="720px"
    >
      <template #status="scope">
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="primary" @click="editRule(scope.row)">编辑</el-button>
        <el-button link type="danger" @click="removeRule(scope.row)">删除</el-button>
      </template>
      <template #dialog="row">
        <PricingRuleForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import { ref } from 'vue'
import PricingRuleForm from './form/create.vue'

const api = 'credit-pricing-rules'
const tableRef = ref()

const columns = [
  { label: '产品 ID', prop: 'product_id', width: 270 },
  { label: '功能编码', prop: 'feature_code', width: 140 },
  { label: '模型 ID', prop: 'model_id', width: 270 },
  { label: '规则编码', prop: 'rule_code', width: 140 },
  { label: '版本', prop: 'version', width: 80 },
  { label: '计费模式', prop: 'billing_mode', width: 110 },
  { label: '输入积分/百万', prop: 'input_credit_rate', width: 130 },
  { label: '输出积分/百万', prop: 'output_credit_rate', width: 130 },
  { label: '固定积分', prop: 'fixed_credits', width: 110 },
  { label: '最低积分', prop: 'minimum_credits', width: 110 },
  { label: '取整方式', prop: 'rounding_mode', width: 110 },
  { label: '生效时间', prop: 'effective_from', width: 190 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { type: 'operate', label: '操作', width: 140, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '产品 ID', name: 'product_id' },
  { type: 'input', label: '功能编码', name: 'feature_code' },
  { type: 'input', label: '模型 ID', name: 'model_id' },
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

const editRule = (row: Record<string, any>) => {
  tableRef.value?.openDialog(row, '编辑积分规则')
}

const removeRule = (row: Record<string, any>) => {
  tableRef.value?.del(api, row.ulid)
}
</script>
