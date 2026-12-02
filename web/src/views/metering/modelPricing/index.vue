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
        <el-button link type="primary" @click="editVersion(scope.row)">编辑</el-button>
        <el-button link type="danger" @click="removeVersion(scope.row)">删除</el-button>
      </template>
      <template #dialog="row">
        <PricingVersionForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import { ref } from 'vue'
import PricingVersionForm from './form/create.vue'

const api = 'model-pricing-versions'
const tableRef = ref()

const columns = [
  { label: '模型 ID', prop: 'model_id', width: 270 },
  { label: '版本', prop: 'version', width: 80 },
  { label: '币种', prop: 'currency', width: 80 },
  { label: '输入价格/百万', prop: 'input_price_per_million', width: 140 },
  { label: '输出价格/百万', prop: 'output_price_per_million', width: 140 },
  { label: '图片价格', prop: 'image_price', width: 120 },
  { label: '视频价格/秒', prop: 'video_price_per_second', width: 130 },
  { label: '固定调用价格', prop: 'fixed_call_price', width: 130 },
  { label: '生效时间', prop: 'effective_from', width: 190 },
  { label: '失效时间', prop: 'effective_until', width: 190 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { type: 'operate', label: '操作', width: 140, update: false, destroy: false }
]

const searchForm = [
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

const editVersion = (row: Record<string, any>) => {
  tableRef.value?.openDialog(row, '编辑价格版本')
}

const removeVersion = (row: Record<string, any>) => {
  tableRef.value?.del(api, row.ulid)
}
</script>
