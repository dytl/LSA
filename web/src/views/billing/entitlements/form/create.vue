<template>
  <el-form ref="formRef" :model="formData" label-width="110px" v-loading="loading" class="pr-4">
    <el-form-item label="权益编码" prop="entitlement_code" :rules="codeRules">
      <el-input v-model="formData.entitlement_code" maxlength="100" placeholder="字母、数字、下划线或中划线" />
    </el-form-item>
    <el-form-item
      label="权益名称"
      prop="entitlement_name"
      :rules="[{ required: true, message: '请填写权益名称', trigger: 'blur' }]"
    >
      <el-input v-model="formData.entitlement_name" maxlength="100" placeholder="请填写权益名称" />
    </el-form-item>
    <el-form-item
      label="权益类型"
      prop="entitlement_type"
      :rules="[{ required: true, message: '请选择权益类型', trigger: 'change' }]"
    >
      <el-select v-model="formData.entitlement_type" class="w-full" placeholder="请选择权益类型">
        <el-option label="布尔型（BOOLEAN）" value="BOOLEAN" />
        <el-option label="配额型（QUOTA）" value="QUOTA" />
        <el-option label="计量型（METERED）" value="METERED" />
      </el-select>
    </el-form-item>
    <el-form-item label="单位" prop="unit">
      <el-input v-model="formData.unit" maxlength="32" placeholder="可选，如 次、GB" />
    </el-form-item>
    <el-form-item label="权益描述" prop="description">
      <el-input v-model="formData.description" type="textarea" :rows="3" maxlength="5000" show-word-limit placeholder="选填" />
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
import type { FormInstance } from 'element-plus'
import { inject, onMounted, ref } from 'vue'

const props = defineProps<{
  primary?: string
  api?: string
}>()

const codeRules = [
  { required: true, message: '请填写权益编码', trigger: 'blur' },
  { pattern: /^[A-Za-z0-9_-]+$/, message: '仅支持字母、数字、下划线和中划线', trigger: 'blur' }
]

const formRef = ref<FormInstance>()
const loading = ref(false)
const submitting = ref(false)

const createFormData = () => ({
  entitlement_code: '',
  entitlement_name: '',
  entitlement_type: 'BOOLEAN',
  unit: '',
  description: '',
  status: 1
})

const formData = ref<ReturnType<typeof createFormData>>(createFormData())

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const load = () => {
  if (!props.primary || !props.api) return

  loading.value = true
  http
    .get(`${props.api}/${props.primary}`)
    .then(r => {
      const data = r.data.data || {}
      formData.value = {
        entitlement_code: data.entitlement_code || '',
        entitlement_name: data.entitlement_name || '',
        entitlement_type: data.entitlement_type || 'BOOLEAN',
        unit: data.unit || '',
        description: data.description || '',
        status: data.status ?? 1
      }
    })
    .finally(() => {
      loading.value = false
    })
}

const submit = () => {
  formRef.value?.validate(valid => {
    if (!valid || !props.api) return

    const payload = {
      entitlement_code: formData.value.entitlement_code.trim(),
      entitlement_name: formData.value.entitlement_name.trim(),
      entitlement_type: formData.value.entitlement_type,
      unit: formData.value.unit || null,
      description: formData.value.description || null,
      status: formData.value.status
    }

    submitting.value = true
    const request = props.primary
      ? http.put(`${props.api}/${props.primary}`, payload)
      : http.post(props.api, payload)

    request
      .then((r: any) => {
        Message.success(r.data.message)
        closeDialog()
      })
      .finally(() => {
        submitting.value = false
      })
  })
}

onMounted(load)
</script>
