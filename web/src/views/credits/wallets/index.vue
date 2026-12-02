<template>
  <div>
    <catch-table ref="tableRef" :columns="columns" :api="api" :search-form="searchForm" :operation="false">
      <template #operation>
        <el-button type="primary" @click="openGrant">人工发放积分</el-button>
      </template>
      <template #available_balance="scope">
        {{ availableBalance(scope.row) }}
      </template>
      <template #status="scope">
        <el-tag :type="statusType(scope.row.status)" size="small">{{ scope.row.status }}</el-tag>
      </template>
    </catch-table>

    <el-dialog v-model="grantVisible" title="人工发放积分" width="min(560px, 94vw)" destroy-on-close>
      <el-form ref="grantFormRef" :model="grantForm" :rules="grantRules" label-width="110px">
        <el-form-item label="租户 ID" prop="tenant_id">
          <el-input v-model="grantForm.tenant_id" maxlength="26" placeholder="租户 ULID" />
        </el-form-item>
        <el-form-item label="产品 ID" prop="product_id">
          <el-input v-model="grantForm.product_id" maxlength="26" placeholder="产品 ULID" />
        </el-form-item>
        <el-form-item label="发放积分" prop="credits">
          <el-input-number v-model="grantForm.credits" :min="1" :step="1" controls-position="right" class="w-full" />
        </el-form-item>
        <el-form-item label="来源类型" prop="source_type">
          <el-select v-model="grantForm.source_type" class="w-full" placeholder="请选择来源类型">
            <el-option label="RECHARGE" value="RECHARGE" />
            <el-option label="GIFT" value="GIFT" />
            <el-option label="ADJUSTMENT" value="ADJUSTMENT" />
          </el-select>
        </el-form-item>
        <el-form-item label="有效天数" prop="valid_days">
          <el-input-number
            v-model="grantForm.valid_days"
            :min="1"
            :step="1"
            controls-position="right"
            placeholder="不填则不过期"
            class="w-full"
          />
        </el-form-item>
        <el-form-item label="发放原因" prop="description">
          <el-input
            v-model="grantForm.description"
            type="textarea"
            :rows="3"
            maxlength="255"
            show-word-limit
            placeholder="选填"
          />
        </el-form-item>
        <el-form-item label="幂等键" prop="idempotency_key">
          <el-input v-model="grantForm.idempotency_key" maxlength="120" placeholder="选填" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="grantVisible = false">取消</el-button>
        <el-button type="primary" :loading="submitting" @click="submitGrant">确定</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import type { FormInstance, FormRules } from 'element-plus'
import { ref } from 'vue'

interface GrantForm {
  tenant_id: string
  product_id: string
  credits: number
  source_type: string
  valid_days?: number
  description: string
  idempotency_key: string
}

const api = 'credits/wallets'
const tableRef = ref()
const grantVisible = ref(false)
const submitting = ref(false)
const grantFormRef = ref<FormInstance>()

const columns = [
  { label: '钱包 ID', prop: 'ulid', width: 270 },
  { label: '租户', prop: 'tenant_id', width: 270 },
  { label: '产品', prop: 'product_id', width: 270 },
  { label: '总余额', prop: 'total_balance', width: 110 },
  { label: '冻结余额', prop: 'frozen_balance', width: 110 },
  { label: '可用余额', prop: 'available_balance', slot: 'available_balance', width: 110 },
  { label: '状态', prop: 'status', slot: 'status', width: 100 },
  { label: '版本', prop: 'version', width: 80 },
  { label: '更新时间', prop: 'updated_at', width: 190 }
]

const searchForm = [
  { type: 'input', label: '租户 ID', name: 'tenant_id' },
  { type: 'input', label: '产品 ID', name: 'product_id' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: [
      { label: 'ACTIVE', value: 'ACTIVE' },
      { label: 'FROZEN', value: 'FROZEN' },
      { label: 'CLOSED', value: 'CLOSED' }
    ]
  }
]

const createGrantForm = (): GrantForm => ({
  tenant_id: '',
  product_id: '',
  credits: 1,
  source_type: 'ADJUSTMENT',
  valid_days: undefined,
  description: '',
  idempotency_key: ''
})

const grantForm = ref<GrantForm>(createGrantForm())

const grantRules: FormRules = {
  tenant_id: [
    { required: true, message: '请填写租户 ULID', trigger: 'blur' },
    { len: 26, message: '租户 ULID 长度应为 26', trigger: 'blur' }
  ],
  product_id: [
    { required: true, message: '请填写产品 ULID', trigger: 'blur' },
    { len: 26, message: '产品 ULID 长度应为 26', trigger: 'blur' }
  ],
  credits: [{ required: true, type: 'number', min: 1, message: '发放积分必须大于 0', trigger: 'change' }]
}

const statusType = (status: string) => {
  if (status === 'ACTIVE') return 'success'
  if (status === 'FROZEN') return 'warning'
  return 'info'
}

const availableBalance = (row: Record<string, any>): number => {
  return Math.max(0, Number(row.total_balance || 0) - Number(row.frozen_balance || 0))
}

const openGrant = () => {
  grantForm.value = createGrantForm()
  grantVisible.value = true
}

const submitGrant = () => {
  grantFormRef.value?.validate(valid => {
    if (!valid) return

    const payload: Record<string, unknown> = {
      tenant_id: grantForm.value.tenant_id,
      product_id: grantForm.value.product_id,
      credits: grantForm.value.credits,
      source_type: grantForm.value.source_type
    }
    if (grantForm.value.valid_days) {
      payload.valid_days = grantForm.value.valid_days
    }
    if (grantForm.value.description) {
      payload.description = grantForm.value.description
    }
    if (grantForm.value.idempotency_key) {
      payload.idempotency_key = grantForm.value.idempotency_key
    }

    submitting.value = true
    http
      .post('credits/grant', payload)
      .then((r: any) => {
        Message.success(r.data.message || '积分发放成功')
        grantVisible.value = false
        tableRef.value?.reset()
      })
      .catch(() => {})
      .finally(() => {
        submitting.value = false
      })
  })
}
</script>
