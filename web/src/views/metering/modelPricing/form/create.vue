<template>
  <el-form ref="formRef" :model="formData" label-width="130px" v-loading="loading" class="pr-4">
    <el-form-item
      label="模型"
      prop="model_id"
      :rules="[{ required: true, message: '请选择模型', trigger: 'change' }]"
    >
      <el-select v-model="formData.model_id" filterable class="w-full" placeholder="请选择模型">
        <el-option
          v-for="item in modelOptions"
          :key="item.ulid"
          :label="`${item.model_name} (${item.model_code})`"
          :value="item.ulid"
        />
      </el-select>
    </el-form-item>
    <el-form-item label="版本" prop="version">
      <el-input-number
        v-model="formData.version"
        :min="1"
        :controls="false"
        class="w-full"
        placeholder="留空自动递增"
      />
    </el-form-item>
    <el-form-item
      label="币种"
      prop="currency"
      :rules="[{ min: 3, max: 3, message: '请输入 3 位币种代码', trigger: 'blur' }]"
    >
      <el-input v-model="formData.currency" maxlength="3" placeholder="CNY" />
    </el-form-item>
    <el-form-item label="输入价格/百万" prop="input_price_per_million">
      <el-input-number v-model="formData.input_price_per_million" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="输出价格/百万" prop="output_price_per_million">
      <el-input-number v-model="formData.output_price_per_million" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="图片价格" prop="image_price">
      <el-input-number v-model="formData.image_price" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="视频价格/秒" prop="video_price_per_second">
      <el-input-number v-model="formData.video_price_per_second" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="固定调用价格" prop="fixed_call_price">
      <el-input-number v-model="formData.fixed_call_price" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="生效时间" prop="effective_from">
      <el-date-picker
        v-model="formData.effective_from"
        type="datetime"
        class="w-full"
        value-format="YYYY-MM-DD HH:mm:ss"
        placeholder="留空表示立即生效"
      />
    </el-form-item>
    <el-form-item label="失效时间" prop="effective_until">
      <el-date-picker
        v-model="formData.effective_until"
        type="datetime"
        class="w-full"
        value-format="YYYY-MM-DD HH:mm:ss"
        placeholder="留空表示长期有效"
      />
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
import { type FormInstance } from 'element-plus'
import { inject, onMounted, ref } from 'vue'

const props = defineProps<{
  primary?: string
  api?: string
}>()

const formRef = ref<FormInstance>()
const loading = ref(false)
const submitting = ref(false)
const modelOptions = ref<Array<Record<string, any>>>([])
const formData = ref<Record<string, any>>({
  model_id: '',
  version: undefined,
  currency: 'CNY',
  input_price_per_million: 0,
  output_price_per_million: 0,
  image_price: 0,
  video_price_per_second: 0,
  fixed_call_price: 0,
  effective_from: '',
  effective_until: '',
  status: 1
})

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const toNumber = (value: any): number => {
  if (value === null || value === undefined || value === '') return 0

  return Number(value)
}

const formatDateTime = (value?: string): string => {
  if (!value) return ''

  return value.replace('T', ' ').slice(0, 19)
}

const loadModels = () => {
  http.get('ai-models', { limit: 100 }).then(r => {
    modelOptions.value = r.data.data || []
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
        model_id: data.model_id || '',
        version: data.version ?? undefined,
        currency: data.currency || 'CNY',
        input_price_per_million: toNumber(data.input_price_per_million),
        output_price_per_million: toNumber(data.output_price_per_million),
        image_price: toNumber(data.image_price),
        video_price_per_second: toNumber(data.video_price_per_second),
        fixed_call_price: toNumber(data.fixed_call_price),
        effective_from: formatDateTime(data.effective_from),
        effective_until: formatDateTime(data.effective_until),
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

    const payload: Record<string, any> = {
      model_id: formData.value.model_id,
      currency: formData.value.currency,
      input_price_per_million: formData.value.input_price_per_million,
      output_price_per_million: formData.value.output_price_per_million,
      image_price: formData.value.image_price,
      video_price_per_second: formData.value.video_price_per_second,
      fixed_call_price: formData.value.fixed_call_price,
      effective_from: formData.value.effective_from || null,
      effective_until: formData.value.effective_until || null,
      status: formData.value.status
    }

    if (formData.value.version) {
      payload.version = formData.value.version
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
  loadModels()
  load()
})
</script>
