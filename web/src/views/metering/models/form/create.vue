<template>
  <el-form ref="formRef" :model="formData" label-width="110px" v-loading="loading" class="pr-4">
    <el-form-item
      label="供应商"
      prop="provider_id"
      :rules="[{ required: true, message: '请选择供应商', trigger: 'change' }]"
    >
      <el-select v-model="formData.provider_id" filterable class="w-full" placeholder="请选择供应商">
        <el-option
          v-for="item in providerOptions"
          :key="item.ulid"
          :label="`${item.provider_name} (${item.provider_code})`"
          :value="item.ulid"
        />
      </el-select>
    </el-form-item>
    <el-form-item
      label="模型编码"
      prop="model_code"
      :rules="[{ required: true, message: '请填写模型编码', trigger: 'blur' }]"
    >
      <el-input v-model="formData.model_code" maxlength="100" placeholder="如 gpt-4o-mini" />
    </el-form-item>
    <el-form-item
      label="模型名称"
      prop="model_name"
      :rules="[{ required: true, message: '请填写模型名称', trigger: 'blur' }]"
    >
      <el-input v-model="formData.model_name" maxlength="190" placeholder="请填写模型名称" />
    </el-form-item>
    <el-form-item
      label="模型类型"
      prop="model_type"
      :rules="[{ required: true, message: '请选择模型类型', trigger: 'change' }]"
    >
      <el-select v-model="formData.model_type" class="w-full" placeholder="请选择模型类型">
        <el-option v-for="item in modelTypes" :key="item.value" :label="item.label" :value="item.value" />
      </el-select>
    </el-form-item>
    <el-form-item
      label="计费单位"
      prop="billing_unit"
      :rules="[{ required: true, message: '请选择计费单位', trigger: 'change' }]"
    >
      <el-select v-model="formData.billing_unit" class="w-full" placeholder="请选择计费单位">
        <el-option v-for="item in billingUnits" :key="item.value" :label="item.label" :value="item.value" />
      </el-select>
    </el-form-item>
    <el-form-item label="状态" prop="status">
      <el-radio-group v-model="formData.status">
        <el-radio :value="1">启用</el-radio>
        <el-radio :value="2">停用</el-radio>
      </el-radio-group>
    </el-form-item>
    <el-form-item label="扩展信息" prop="metadata" :rules="[{ validator: validateMetadata, trigger: 'blur' }]">
      <el-input
        v-model="formData.metadata"
        type="textarea"
        :rows="4"
        placeholder='可选，JSON 格式，如 {"context_window": 128000}'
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

const modelTypes = [
  { label: '文本', value: 'TEXT' },
  { label: '图像', value: 'IMAGE' },
  { label: '视频', value: 'VIDEO' },
  { label: '音频', value: 'AUDIO' }
]

const billingUnits = [
  { label: 'Token', value: 'TOKEN' },
  { label: '图片', value: 'IMAGE' },
  { label: '秒', value: 'SECOND' },
  { label: '调用次数', value: 'CALL' },
  { label: '固定', value: 'FIXED' }
]

const formRef = ref<FormInstance>()
const loading = ref(false)
const submitting = ref(false)
const providerOptions = ref<Array<Record<string, any>>>([])
const formData = ref<Record<string, any>>({
  provider_id: '',
  model_code: '',
  model_name: '',
  model_type: 'TEXT',
  billing_unit: 'TOKEN',
  status: 1,
  metadata: ''
})

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const validateMetadata = (_rule: any, value: string, callback: (error?: Error) => void) => {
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

const parseMetadata = (text: string): Record<string, any> | null => {
  const value = text.trim()

  if (!value) return null

  try {
    const parsed = JSON.parse(value)
    return parsed && typeof parsed === 'object' ? parsed : null
  } catch {
    return null
  }
}

const loadProviders = () => {
  http.get('ai-providers', { limit: 100 }).then(r => {
    providerOptions.value = r.data.data || []
  })
}

const load = () => {
  if (!props.primary || !props.api) return

  loading.value = true
  http
    .get(`${props.api}/${props.primary}`)
    .then(r => {
      const data = r.data.data || {}
      formData.value = {
        provider_id: data.provider_id || '',
        model_code: data.model_code || '',
        model_name: data.model_name || '',
        model_type: data.model_type || 'TEXT',
        billing_unit: data.billing_unit || 'TOKEN',
        status: data.status ?? 1,
        metadata: data.metadata ? JSON.stringify(data.metadata, null, 2) : ''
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
      provider_id: formData.value.provider_id,
      model_code: formData.value.model_code,
      model_name: formData.value.model_name,
      model_type: formData.value.model_type,
      billing_unit: formData.value.billing_unit,
      status: formData.value.status,
      metadata: parseMetadata(formData.value.metadata)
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

onMounted(() => {
  loadProviders()
  load()
})
</script>
