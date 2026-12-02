<template>
  <el-form ref="formRef" :model="formData" label-width="110px" v-loading="loading" class="pr-4">
    <el-form-item
      label="供应商编码"
      prop="provider_code"
      :rules="[{ required: true, message: '请填写供应商编码', trigger: 'blur' }]"
    >
      <el-input v-model="formData.provider_code" maxlength="64" placeholder="如 openai" />
    </el-form-item>
    <el-form-item
      label="供应商名称"
      prop="provider_name"
      :rules="[{ required: true, message: '请填写供应商名称', trigger: 'blur' }]"
    >
      <el-input v-model="formData.provider_name" maxlength="100" placeholder="请填写供应商名称" />
    </el-form-item>
    <el-form-item label="状态" prop="status">
      <el-radio-group v-model="formData.status">
        <el-radio :value="1">启用</el-radio>
        <el-radio :value="2">停用</el-radio>
      </el-radio-group>
    </el-form-item>
    <el-form-item label="供应商配置" prop="config" :rules="[{ validator: validateConfig, trigger: 'blur' }]">
      <el-input
        v-model="formData.config"
        type="textarea"
        :rows="4"
        placeholder='可选，JSON 格式，如 {"base_url": "https://api.openai.com"}'
      />
    </el-form-item>
    <div class="flex justify-end">
      <el-button type="primary" :loading="submitting" @click="submit">保存</el-button>
    </div>
  </el-form>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import { type FormInstance } from 'element-plus'
import { inject, onMounted, ref } from 'vue'

const props = defineProps<{
  primary?: string
  api?: string
}>()

const formRef = ref<FormInstance>()
const loading = ref(false)
const submitting = ref(false)
const formData = ref<Record<string, any>>({
  provider_code: '',
  provider_name: '',
  status: 1,
  config: ''
})

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const validateConfig = (_rule: any, value: string, callback: (error?: Error) => void) => {
  const text = (value || '').trim()

  if (!text) return callback()

  try {
    const parsed = JSON.parse(text)
    if (parsed === null || typeof parsed !== 'object') {
      return callback(new Error('请输入合法的 JSON 对象'))
    }
    callback()
  } catch {
    callback(new Error('请输入合法的 JSON 对象'))
  }
}

const parseConfig = (text: string): Record<string, any> | null => {
  const value = text.trim()

  if (!value) return null

  try {
    const parsed = JSON.parse(value)
    return parsed && typeof parsed === 'object' ? parsed : null
  } catch {
    return null
  }
}

const load = () => {
  if (!props.primary || !props.api) return

  loading.value = true
  http
    .get(`${props.api}/${props.primary}`)
    .then(r => {
      const data = r.data.data || {}
      formData.value = {
        provider_code: data.provider_code || '',
        provider_name: data.provider_name || '',
        status: data.status ?? 1,
        config: data.config ? JSON.stringify(data.config, null, 2) : ''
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
      provider_code: formData.value.provider_code,
      provider_name: formData.value.provider_name,
      status: formData.value.status,
      config: parseConfig(formData.value.config)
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
