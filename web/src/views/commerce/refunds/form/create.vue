<template>
  <el-form ref="formRef" :model="formData" label-width="130px" class="pr-4">
    <el-form-item
      label="订单 ID"
      prop="order_id"
      :rules="[
        { required: true, message: '请填写订单 ID', trigger: 'blur' },
        { len: 26, message: '订单 ID 为 26 位 ULID', trigger: 'blur' }
      ]"
    >
      <el-input v-model="formData.order_id" maxlength="26" placeholder="订单 ULID" />
    </el-form-item>
    <el-form-item
      label="退款金额（分）"
      prop="amount_minor"
      :rules="[{ required: true, type: 'number', min: 1, message: '退款金额必须大于 0', trigger: 'change' }]"
    >
      <el-input-number
        v-model="formData.amount_minor"
        :min="1"
        :step="1"
        :controls="false"
        class="w-full"
      />
    </el-form-item>
    <el-form-item label="退款原因" prop="reason">
      <el-input
        v-model="formData.reason"
        type="textarea"
        :rows="3"
        maxlength="255"
        show-word-limit
        placeholder="选填"
      />
    </el-form-item>
    <el-form-item label="幂等键" prop="idempotency_key">
      <el-input v-model="formData.idempotency_key" maxlength="120" placeholder="选填，重复提交时用于幂等" />
    </el-form-item>
    <div class="flex justify-end">
      <el-button type="primary" :loading="submitting" @click="submit">发起退款</el-button>
    </div>
  </el-form>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import { type FormInstance } from 'element-plus'
import { inject, ref } from 'vue'

const props = defineProps<{
  orderId?: string
  api?: string
}>()

const formRef = ref<FormInstance>()
const submitting = ref(false)
const formData = ref<Record<string, any>>({
  order_id: props.orderId || '',
  amount_minor: undefined,
  reason: '',
  idempotency_key: ''
})

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const submit = () => {
  formRef.value?.validate(valid => {
    if (!valid) return

    const payload: Record<string, any> = {
      order_id: (formData.value.order_id || '').trim(),
      amount_minor: Number(formData.value.amount_minor)
    }

    const reason = (formData.value.reason || '').trim()
    if (reason) payload.reason = reason

    const idempotencyKey = (formData.value.idempotency_key || '').trim()
    if (idempotencyKey) payload.idempotency_key = idempotencyKey

    submitting.value = true
    http
      .post(props.api || 'refunds', payload)
      .then((r: any) => {
        Message.success(r.data.message)
        closeDialog()
      })
      .finally(() => {
        submitting.value = false
      })
  })
}
</script>
