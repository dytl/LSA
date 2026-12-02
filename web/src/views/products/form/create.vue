<template>
  <el-form ref="formRef" :model="formData" label-width="120px" v-loading="loading" class="pr-4">
    <el-form-item label="产品编码" prop="product_code" :rules="codeRules">
      <el-input v-model="formData.product_code" maxlength="64" placeholder="小写字母、数字或下划线" />
    </el-form-item>
    <el-form-item
      label="产品名称"
      prop="product_name"
      :rules="[{ required: true, message: '请填写产品名称', trigger: 'blur' }]"
    >
      <el-input v-model="formData.product_name" maxlength="190" placeholder="请填写产品名称" />
    </el-form-item>
    <el-form-item label="产品描述" prop="description">
      <el-input
        v-model="formData.description"
        type="textarea"
        :rows="3"
        maxlength="5000"
        show-word-limit
        placeholder="请填写产品描述"
      />
    </el-form-item>
    <el-form-item label="产品地址" prop="base_url">
      <el-input v-model="formData.base_url" maxlength="500" placeholder="https://example.com" />
    </el-form-item>
    <el-form-item label="状态" prop="status">
      <el-radio-group v-model="formData.status">
        <el-radio :value="1">启用</el-radio>
        <el-radio :value="2">停用</el-radio>
      </el-radio-group>
    </el-form-item>
    <el-form-item
      label="产品配置"
      prop="config_text"
      :rules="[{ validator: validateConfig, trigger: 'blur' }]"
    >
      <el-input
        v-model="formData.config_text"
        type="textarea"
        :rows="4"
        placeholder='可选，JSON 格式，如 {"key": "value"}'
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

const codeRules = [
  { required: true, message: '请填写产品编码', trigger: 'blur' },
  { pattern: /^[a-z0-9_]+$/, message: '仅支持小写字母、数字和下划线', trigger: 'blur' }
]

const formRef = ref<FormInstance>()
const loading = ref(false)
const submitting = ref(false)
const formData = ref<Record<string, any>>({
  product_code: '',
  product_name: '',
  description: '',
  base_url: '',
  status: 1,
  config_text: ''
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
        product_code: data.product_code || '',
        product_name: data.product_name || '',
        description: data.description || '',
        base_url: data.base_url || '',
        status: data.status ?? 1,
        config_text: data.config ? JSON.stringify(data.config, null, 2) : ''
      }
    })
    .finally(() => {
      loading.value = false
    })
}

const submit = () => {
  formRef.value?.validate(valid => {
    if (!valid || !props.api) return

    const payload: Record<string, any> = {
      product_code: formData.value.product_code,
      product_name: formData.value.product_name,
      description: formData.value.description || null,
      base_url: formData.value.base_url || null,
      status: formData.value.status,
      config: parseConfig(formData.value.config_text)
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
