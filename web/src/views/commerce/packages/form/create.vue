<template>
  <el-form ref="formRef" :model="formData" label-width="130px" v-loading="loading" class="pr-4">
    <el-form-item
      label="产品"
      prop="product_id"
      :rules="[{ required: true, message: '请选择产品', trigger: 'change' }]"
    >
      <el-select v-model="formData.product_id" filterable class="w-full" placeholder="请选择产品">
        <el-option
          v-for="item in productOptions"
          :key="item.ulid"
          :label="`${item.product_name}（${item.product_code}）`"
          :value="item.ulid"
        />
      </el-select>
    </el-form-item>
    <el-form-item
      label="商品编码"
      prop="package_code"
      :rules="[{ required: true, message: '请填写商品编码', trigger: 'blur' }]"
    >
      <el-input v-model="formData.package_code" maxlength="64" placeholder="同一产品下唯一" />
    </el-form-item>
    <el-form-item
      label="商品名称"
      prop="package_name"
      :rules="[{ required: true, message: '请填写商品名称', trigger: 'blur' }]"
    >
      <el-input v-model="formData.package_name" maxlength="190" placeholder="请填写商品名称" />
    </el-form-item>
    <el-form-item
      label="积分数量"
      prop="credits"
      :rules="[{ required: true, type: 'number', min: 1, message: '积分数量必须大于 0', trigger: 'change' }]"
    >
      <el-input-number
        v-model="formData.credits"
        :min="1"
        :step="1"
        :controls="false"
        class="w-full"
      />
    </el-form-item>
    <el-form-item
      label="价格（分）"
      prop="price_minor"
      :rules="[{ required: true, type: 'number', min: 0, message: '请填写价格（分）', trigger: 'change' }]"
    >
      <el-input-number
        v-model="formData.price_minor"
        :min="0"
        :step="1"
        :controls="false"
        class="w-full"
      />
    </el-form-item>
    <el-form-item label="币种" prop="currency">
      <el-input v-model="formData.currency" maxlength="3" placeholder="CNY" />
    </el-form-item>
    <el-form-item label="有效期（天）" prop="validity_days">
      <el-input-number
        v-model="formData.validity_days"
        :min="1"
        :step="1"
        :controls="false"
        placeholder="留空表示长期有效"
        class="w-full"
      />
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
const productOptions = ref<Array<Record<string, any>>>([])
const formData = ref<Record<string, any>>({
  product_id: '',
  package_code: '',
  package_name: '',
  credits: 1,
  price_minor: 0,
  currency: 'CNY',
  validity_days: undefined,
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

const load = () => {
  if (!props.primary || !props.api) return

  loading.value = true
  http
    .get(`${props.api}/${props.primary}`)
    .then(r => {
      const data = r.data.data || {}
      formData.value = {
        product_id: data.product_id || '',
        package_code: data.package_code || '',
        package_name: data.package_name || '',
        credits: data.credits ?? 1,
        price_minor: data.price_minor ?? 0,
        currency: data.currency || 'CNY',
        validity_days: data.validity_days ?? undefined,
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
      package_code: (formData.value.package_code || '').trim(),
      package_name: (formData.value.package_name || '').trim(),
      credits: Number(formData.value.credits),
      price_minor: Number(formData.value.price_minor),
      currency: (formData.value.currency || 'CNY').toUpperCase(),
      validity_days: formData.value.validity_days ? Number(formData.value.validity_days) : null,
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
  load()
})
</script>
