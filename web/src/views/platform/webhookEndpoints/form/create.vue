<template>
  <el-form ref="formRef" :model="formData" label-width="120px" v-loading="loading" class="pr-4">
    <el-form-item
      label="产品 ID"
      prop="product_id"
      :rules="[{ required: true, message: '请填写产品 ID', trigger: 'blur' }]"
    >
      <el-input v-model="formData.product_id" :disabled="!!props.primary" maxlength="26" placeholder="产品 ULID" />
    </el-form-item>
    <el-form-item
      label="回调地址"
      prop="endpoint_url"
      :rules="[{ required: true, message: '请填写回调地址', trigger: 'blur' }]"
    >
      <el-input v-model="formData.endpoint_url" maxlength="500" placeholder="https://example.com/webhook" />
    </el-form-item>
    <el-form-item
      label="订阅事件"
      prop="event_types"
      :rules="[{ required: true, type: 'array', min: 1, message: '至少选择一个事件', trigger: 'change' }]"
    >
      <el-select v-model="formData.event_types" multiple filterable class="w-full" placeholder="请选择事件">
        <el-option v-for="type in eventTypes" :key="type" :label="type" :value="type" />
      </el-select>
    </el-form-item>
    <el-form-item label="状态" prop="status">
      <el-radio-group v-model="formData.status">
        <el-radio :value="1">启用</el-radio>
        <el-radio :value="2">停用</el-radio>
      </el-radio-group>
    </el-form-item>
    <div class="flex justify-end">
      <el-button type="primary" :loading="submitting" @click="submit">保存</el-button>
    </div>
  </el-form>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import { ElMessageBox, type FormInstance } from 'element-plus'
import { inject, onMounted, ref } from 'vue'

const props = defineProps<{
  primary?: string
  api?: string
}>()

const eventTypes = [
  'subscription.created',
  'subscription.updated',
  'subscription.expired',
  'subscription.canceled',
  'entitlement.updated',
  'wallet.credited',
  'wallet.adjusted',
  'credit.reservation.expired',
  'credit.settled',
  'order.paid',
  'order.refunded'
]

const formRef = ref<FormInstance>()
const loading = ref(false)
const submitting = ref(false)
const formData = ref<Record<string, any>>({
  product_id: '',
  endpoint_url: '',
  event_types: [],
  status: 1
})

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const load = () => {
  if (!props.primary || !props.api) return
  loading.value = true
  http
    .get(`${props.api}/${props.primary}`)
    .then(r => {
      formData.value = r.data.data
    })
    .finally(() => {
      loading.value = false
    })
}

const submit = () => {
  formRef.value?.validate(valid => {
    if (!valid || !props.api) return

    submitting.value = true
    const request = props.primary
      ? http.put(`${props.api}/${props.primary}`, formData.value)
      : http.post(props.api, formData.value)

    request
      .then((r: any) => {
        Message.success(r.data.message)
        const secret = r.data.data?.secret
        if (!props.primary && secret) {
          ElMessageBox.alert(secret, '签名密钥（仅展示一次）', { confirmButtonText: '已保存' }).then(() =>
            closeDialog()
          )
        } else {
          closeDialog()
        }
      })
      .finally(() => {
        submitting.value = false
      })
  })
}

onMounted(load)
</script>
