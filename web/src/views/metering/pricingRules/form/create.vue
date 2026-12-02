<template>
  <el-form ref="formRef" :model="formData" label-width="140px" v-loading="loading" class="pr-4">
    <el-form-item
      label="产品"
      prop="product_id"
      :rules="[{ required: true, message: '请选择产品', trigger: 'change' }]"
    >
      <el-select v-model="formData.product_id" filterable class="w-full" placeholder="请选择产品">
        <el-option
          v-for="item in productOptions"
          :key="item.ulid"
          :label="`${item.product_name} (${item.product_code})`"
          :value="item.ulid"
        />
      </el-select>
    </el-form-item>
    <el-form-item label="功能编码" prop="feature_code">
      <el-input v-model="formData.feature_code" maxlength="100" placeholder="可选，留空表示通用规则" />
    </el-form-item>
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
    <el-form-item
      label="规则编码"
      prop="rule_code"
      :rules="[{ required: true, message: '请填写规则编码', trigger: 'blur' }]"
    >
      <el-input v-model="formData.rule_code" maxlength="64" placeholder="如 default" />
    </el-form-item>
    <el-form-item
      label="版本"
      prop="version"
      :rules="[{ required: true, message: '请填写版本号', trigger: 'blur' }]"
    >
      <el-input-number v-model="formData.version" :min="1" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item
      label="计费模式"
      prop="billing_mode"
      :rules="[{ required: true, message: '请选择计费模式', trigger: 'change' }]"
    >
      <el-select v-model="formData.billing_mode" class="w-full" placeholder="请选择计费模式">
        <el-option v-for="item in billingModes" :key="item.value" :label="item.label" :value="item.value" />
      </el-select>
    </el-form-item>
    <el-form-item label="输入积分/百万" prop="input_credit_rate">
      <el-input-number v-model="formData.input_credit_rate" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="输出积分/百万" prop="output_credit_rate">
      <el-input-number v-model="formData.output_credit_rate" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="图片积分" prop="image_credit_rate">
      <el-input-number v-model="formData.image_credit_rate" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="视频积分" prop="video_credit_rate">
      <el-input-number v-model="formData.video_credit_rate" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="固定积分" prop="fixed_credits">
      <el-input-number v-model="formData.fixed_credits" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="最低积分" prop="minimum_credits">
      <el-input-number v-model="formData.minimum_credits" :min="0" :controls="false" class="w-full" />
    </el-form-item>
    <el-form-item label="取整方式" prop="rounding_mode">
      <el-select v-model="formData.rounding_mode" class="w-full" placeholder="请选择取整方式">
        <el-option v-for="item in roundingModes" :key="item.value" :label="item.label" :value="item.value" />
      </el-select>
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

const billingModes = [
  { label: 'Token', value: 'TOKEN' },
  { label: '图片', value: 'IMAGE' },
  { label: '视频', value: 'VIDEO' },
  { label: '调用次数', value: 'CALL' },
  { label: '固定', value: 'FIXED' }
]

const roundingModes = [
  { label: '向上取整', value: 'CEIL' },
  { label: '向下取整', value: 'FLOOR' },
  { label: '四舍五入', value: 'HALF_UP' }
]

const formRef = ref<FormInstance>()
const loading = ref(false)
const submitting = ref(false)
const productOptions = ref<Array<Record<string, any>>>([])
const modelOptions = ref<Array<Record<string, any>>>([])
const formData = ref<Record<string, any>>({
  product_id: '',
  feature_code: '',
  model_id: '',
  rule_code: '',
  version: 1,
  billing_mode: 'TOKEN',
  input_credit_rate: 0,
  output_credit_rate: 0,
  image_credit_rate: 0,
  video_credit_rate: 0,
  fixed_credits: 0,
  minimum_credits: 0,
  rounding_mode: 'CEIL',
  effective_from: '',
  effective_until: '',
  status: 1
})

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const formatDateTime = (value?: string): string => {
  if (!value) return ''

  return value.replace('T', ' ').slice(0, 19)
}

const loadProducts = () => {
  http.get('products', { limit: 100 }).then(r => {
    productOptions.value = r.data.data || []
  })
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
        product_id: data.product_id || '',
        feature_code: data.feature_code || '',
        model_id: data.model_id || '',
        rule_code: data.rule_code || '',
        version: data.version ?? 1,
        billing_mode: data.billing_mode || 'TOKEN',
        input_credit_rate: data.input_credit_rate ?? 0,
        output_credit_rate: data.output_credit_rate ?? 0,
        image_credit_rate: data.image_credit_rate ?? 0,
        video_credit_rate: data.video_credit_rate ?? 0,
        fixed_credits: data.fixed_credits ?? 0,
        minimum_credits: data.minimum_credits ?? 0,
        rounding_mode: data.rounding_mode || 'CEIL',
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

    const payload = {
      product_id: formData.value.product_id,
      feature_code: formData.value.feature_code || null,
      model_id: formData.value.model_id,
      rule_code: formData.value.rule_code,
      version: formData.value.version,
      billing_mode: formData.value.billing_mode,
      input_credit_rate: formData.value.input_credit_rate,
      output_credit_rate: formData.value.output_credit_rate,
      image_credit_rate: formData.value.image_credit_rate,
      video_credit_rate: formData.value.video_credit_rate,
      fixed_credits: formData.value.fixed_credits,
      minimum_credits: formData.value.minimum_credits,
      rounding_mode: formData.value.rounding_mode,
      effective_from: formData.value.effective_from || null,
      effective_until: formData.value.effective_until || null,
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

onMounted(() => {
  loadProducts()
  loadModels()
  load()
})
</script>
