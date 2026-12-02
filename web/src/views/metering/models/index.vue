<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      dialog-width="620px"
    >
      <template #provider="scope">
        {{ scope.row.provider?.provider_name || scope.row.provider_id }}
      </template>
      <template #model_type="scope">
        <el-tag size="small">{{ modelTypeLabel(scope.row.model_type) }}</el-tag>
      </template>
      <template #status="scope">
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="primary" @click="editModel(scope.row)">编辑</el-button>
        <el-button link type="danger" @click="removeModel(scope.row)">删除</el-button>
      </template>
      <template #dialog="row">
        <ModelForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>
  </div>
</template>

<script lang="ts" setup>
import { ref } from 'vue'
import ModelForm from './form/create.vue'

const api = 'ai-models'
const tableRef = ref()

const modelTypes: Record<string, string> = {
  TEXT: '文本',
  IMAGE: '图像',
  VIDEO: '视频',
  AUDIO: '音频'
}

const modelTypeLabel = (value: string) => modelTypes[value] || value

const columns = [
  { label: '供应商', prop: 'provider', slot: 'provider', 'min-width': 160 },
  { label: '模型编码', prop: 'model_code', width: 180 },
  { label: '模型名称', prop: 'model_name', 'min-width': 160 },
  { label: '模型类型', prop: 'model_type', slot: 'model_type', width: 100 },
  { label: '计费单位', prop: 'billing_unit', width: 100 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 140, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '供应商 ID', name: 'provider_id' },
  { type: 'input', label: '模型编码', name: 'model_code' },
  {
    type: 'select',
    label: '模型类型',
    name: 'model_type',
    options: [
      { label: '文本', value: 'TEXT' },
      { label: '图像', value: 'IMAGE' },
      { label: '视频', value: 'VIDEO' },
      { label: '音频', value: 'AUDIO' }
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

const editModel = (row: Record<string, any>) => {
  tableRef.value?.openDialog(row, '编辑模型')
}

const removeModel = (row: Record<string, any>) => {
  tableRef.value?.del(api, row.ulid)
}
</script>
