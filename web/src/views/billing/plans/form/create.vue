<template>
  <el-form ref="formRef" :model="formData" label-width="120px" v-loading="loading" class="pr-4">
    <el-divider content-position="left">基本信息</el-divider>

    <div class="grid grid-cols-1 gap-x-4 md:grid-cols-2">
      <el-form-item label="套餐编码" prop="plan_code" :rules="codeRules">
        <el-input v-model="formData.plan_code" maxlength="64" placeholder="字母、数字、下划线或中划线" />
      </el-form-item>
      <el-form-item
        label="套餐名称"
        prop="plan_name"
        :rules="[{ required: true, message: '请填写套餐名称', trigger: 'blur' }]"
      >
        <el-input v-model="formData.plan_name" maxlength="100" placeholder="请填写套餐名称" />
      </el-form-item>
      <el-form-item label="套餐类型" prop="plan_type">
        <el-input v-model="formData.plan_type" maxlength="32" placeholder="可选，如 standard" />
      </el-form-item>
      <el-form-item
        label="计费周期"
        prop="billing_cycle"
        :rules="[{ required: true, message: '请选择计费周期', trigger: 'change' }]"
      >
        <el-select v-model="formData.billing_cycle" class="w-full" placeholder="请选择计费周期">
          <el-option label="月付" value="month" />
          <el-option label="年付" value="year" />
          <el-option label="永久" value="lifetime" />
        </el-select>
      </el-form-item>
      <el-form-item label="排序" prop="sort_order">
        <el-input-number v-model="formData.sort_order" :min="0" :step="1" controls-position="right" class="w-full" />
      </el-form-item>
      <el-form-item label="状态" prop="status">
        <el-radio-group v-model="formData.status">
          <el-radio :value="1">启用</el-radio>
          <el-radio :value="2">停用</el-radio>
        </el-radio-group>
      </el-form-item>
    </div>

    <el-form-item label="套餐描述" prop="description">
      <el-input v-model="formData.description" type="textarea" :rows="3" maxlength="5000" show-word-limit placeholder="选填" />
    </el-form-item>

    <el-divider content-position="left">适用产品</el-divider>

    <el-form-item label="适用产品" prop="product_ids">
      <el-select
        v-model="formData.product_ids"
        multiple
        filterable
        clearable
        class="w-full"
        placeholder="请选择适用产品（products.ulid）"
      >
        <el-option
          v-for="product in products"
          :key="product.ulid"
          :label="`${product.product_name}（${product.product_code}）`"
          :value="product.ulid"
        />
      </el-select>
    </el-form-item>

    <el-divider content-position="left">价格配置</el-divider>

    <div v-if="existingPrices.length" class="mb-3">
      <div class="mb-2 text-sm text-slate-500">已有价格（历史价格不可修改，调价请新增价格记录）</div>
      <el-tag v-for="price in existingPrices" :key="price.ulid" type="info" class="mr-2 mb-2">
        {{ price.price_code }}｜{{ formatAmount(price.amount_minor, price.currency) }}｜{{
          billingCycleLabel(price.billing_cycle)
        }}
      </el-tag>
    </div>

    <div
      v-for="(price, index) in formData.prices"
      :key="`price-${index}`"
      class="mb-3 rounded border border-gray-200 p-3 dark:border-gray-700"
    >
      <div class="grid grid-cols-1 gap-x-4 md:grid-cols-2">
        <el-form-item
          label="价格编码"
          :prop="`prices.${index}.price_code`"
          :rules="[{ required: true, message: '请填写价格编码', trigger: 'blur' }]"
        >
          <el-input v-model="price.price_code" maxlength="64" placeholder="价格唯一编码" />
        </el-form-item>
        <el-form-item
          label="金额（分）"
          :prop="`prices.${index}.amount_minor`"
          :rules="[{ required: true, type: 'number', min: 0, message: '请填写金额（分）', trigger: 'change' }]"
        >
          <el-input-number v-model="price.amount_minor" :min="0" :step="1" controls-position="right" class="w-full" />
        </el-form-item>
        <el-form-item label="币种" :prop="`prices.${index}.currency`">
          <el-input v-model="price.currency" maxlength="3" placeholder="CNY" />
        </el-form-item>
        <el-form-item label="试用天数" :prop="`prices.${index}.trial_days`">
          <el-input-number v-model="price.trial_days" :min="0" :step="1" controls-position="right" class="w-full" />
        </el-form-item>
        <el-form-item label="计费周期" :prop="`prices.${index}.billing_cycle`">
          <el-select v-model="price.billing_cycle" class="w-full">
            <el-option label="月付" value="month" />
            <el-option label="年付" value="year" />
            <el-option label="永久" value="lifetime" />
          </el-select>
        </el-form-item>
        <el-form-item label="状态" :prop="`prices.${index}.status`">
          <el-select v-model="price.status" class="w-full">
            <el-option label="启用" :value="1" />
            <el-option label="停用" :value="2" />
          </el-select>
        </el-form-item>
      </div>
      <div class="flex justify-end">
        <el-button link type="danger" @click="removePrice(index)">移除</el-button>
      </div>
    </div>

    <el-button class="mb-4" @click="addPrice">新增价格</el-button>

    <el-divider content-position="left">套餐权益</el-divider>

    <div
      v-for="(item, index) in formData.entitlements"
      :key="`entitlement-${index}`"
      class="mb-3 rounded border border-gray-200 p-3 dark:border-gray-700"
    >
      <div class="grid grid-cols-1 gap-x-4 md:grid-cols-2">
        <el-form-item
          label="权益"
          :prop="`entitlements.${index}.entitlement_id`"
          :rules="[{ required: true, message: '请选择权益', trigger: 'change' }]"
        >
          <el-select v-model="item.entitlement_id" filterable class="w-full" placeholder="请选择权益">
            <el-option
              v-for="entitlement in entitlements"
              :key="entitlement.ulid"
              :label="`${entitlement.entitlement_name}（${entitlement.entitlement_code}）`"
              :value="entitlement.ulid"
            />
          </el-select>
        </el-form-item>
        <el-form-item label="限额" :prop="`entitlements.${index}.limit_value`">
          <el-input-number v-model="item.limit_value" :min="0" :step="1" controls-position="right" class="w-full" />
        </el-form-item>
        <el-form-item label="限额模式" :prop="`entitlements.${index}.limit_mode`">
          <el-select v-model="item.limit_mode" class="w-full">
            <el-option label="硬限制" value="HARD" />
            <el-option label="软限制" value="SOFT" />
          </el-select>
        </el-form-item>
        <el-form-item label="重置周期" :prop="`entitlements.${index}.period`">
          <el-select v-model="item.period" class="w-full">
            <el-option label="按日" value="day" />
            <el-option label="按月" value="month" />
            <el-option label="按年" value="year" />
            <el-option label="永久" value="lifetime" />
          </el-select>
        </el-form-item>
      </div>
      <div class="flex justify-end">
        <el-button link type="danger" @click="removeEntitlement(index)">移除</el-button>
      </div>
    </div>

    <el-button class="mb-4" @click="addEntitlement">新增权益</el-button>

    <el-divider content-position="left">积分发放规则</el-divider>

    <div v-if="existingCreditGrants.length" class="mb-3">
      <div class="mb-2 text-sm text-slate-500">已有发放规则（变更将按版本追加，不会覆盖历史记录）</div>
      <el-tag v-for="grant in existingCreditGrants" :key="grant.ulid" type="info" class="mr-2 mb-2">
        {{ grant.rule_code }}｜{{ grant.credits }} 积分｜V{{ grant.version }}
      </el-tag>
    </div>

    <div
      v-for="(grant, index) in formData.credit_grants"
      :key="`grant-${index}`"
      class="mb-3 rounded border border-gray-200 p-3 dark:border-gray-700"
    >
      <div class="grid grid-cols-1 gap-x-4 md:grid-cols-2">
        <el-form-item
          label="产品"
          :prop="`credit_grants.${index}.product_id`"
          :rules="[{ required: true, message: '请选择产品', trigger: 'change' }]"
        >
          <el-select v-model="grant.product_id" filterable class="w-full" placeholder="请选择产品">
            <el-option
              v-for="product in products"
              :key="product.ulid"
              :label="`${product.product_name}（${product.product_code}）`"
              :value="product.ulid"
            />
          </el-select>
        </el-form-item>
        <el-form-item
          label="规则编码"
          :prop="`credit_grants.${index}.rule_code`"
          :rules="[{ required: true, message: '请填写规则编码', trigger: 'blur' }]"
        >
          <el-input v-model="grant.rule_code" maxlength="64" placeholder="规则唯一编码" />
        </el-form-item>
        <el-form-item
          label="积分数量"
          :prop="`credit_grants.${index}.credits`"
          :rules="[{ required: true, type: 'number', min: 0, message: '请填写积分数量', trigger: 'change' }]"
        >
          <el-input-number v-model="grant.credits" :min="0" :step="1" controls-position="right" class="w-full" />
        </el-form-item>
        <el-form-item label="发放时机" :prop="`credit_grants.${index}.grant_timing`">
          <el-select v-model="grant.grant_timing" class="w-full">
            <el-option label="订阅时" value="ON_SUBSCRIBE" />
            <el-option label="续费时" value="RENEWAL" />
            <el-option label="一次性" value="ONE_TIME" />
          </el-select>
        </el-form-item>
        <el-form-item label="发放周期" :prop="`credit_grants.${index}.grant_cycle`">
          <el-select v-model="grant.grant_cycle" class="w-full">
            <el-option label="一次" value="ONCE" />
            <el-option label="每月" value="MONTH" />
            <el-option label="每年" value="YEAR" />
          </el-select>
        </el-form-item>
        <el-form-item label="有效天数" :prop="`credit_grants.${index}.validity_days`">
          <el-input-number
            v-model="grant.validity_days"
            :min="1"
            :step="1"
            controls-position="right"
            placeholder="留空表示不过期"
            class="w-full"
          />
        </el-form-item>
      </div>
      <div class="flex justify-end">
        <el-button link type="danger" @click="removeCreditGrant(index)">移除</el-button>
      </div>
    </div>

    <el-button class="mb-4" @click="addCreditGrant">新增发放规则</el-button>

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
  { required: true, message: '请填写套餐编码', trigger: 'blur' },
  { pattern: /^[A-Za-z0-9_-]+$/, message: '仅支持字母、数字、下划线和中划线', trigger: 'blur' }
]

const formRef = ref<FormInstance>()
const loading = ref(false)
const submitting = ref(false)
const products = ref<Record<string, any>[]>([])
const entitlements = ref<Record<string, any>[]>([])
const existingPrices = ref<Record<string, any>[]>([])
const existingCreditGrants = ref<Record<string, any>[]>([])

const createFormData = () => ({
  plan_code: '',
  plan_name: '',
  description: '',
  plan_type: '',
  billing_cycle: 'month',
  status: 1,
  sort_order: 0,
  product_ids: [] as string[],
  prices: [] as Record<string, any>[],
  entitlements: [] as Record<string, any>[],
  credit_grants: [] as Record<string, any>[]
})

const formData = ref<ReturnType<typeof createFormData>>(createFormData())

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const billingCycleLabel = (cycle: string) => {
  const labels: Record<string, string> = {
    month: '月付',
    year: '年付',
    lifetime: '永久'
  }

  return labels[cycle] || cycle || '-'
}

const formatAmount = (amount: number, currency: string) => {
  return `${currency || 'CNY'} ${(Number(amount || 0) / 100).toFixed(2)}`
}

const loadOptions = () => {
  http.get('products', { limit: 100 }).then(r => {
    products.value = r.data.data || []
  })
  http.get('entitlements', { limit: 100 }).then(r => {
    entitlements.value = r.data.data || []
  })
}

const load = () => {
  if (!props.primary || !props.api) return

  loading.value = true
  http
    .get(`${props.api}/${props.primary}`)
    .then(r => {
      const data = r.data.data || {}
      const grants = data.credit_grants || data.creditGrants || []

      formData.value = {
        plan_code: data.plan_code || '',
        plan_name: data.plan_name || '',
        description: data.description || '',
        plan_type: data.plan_type || '',
        billing_cycle: data.billing_cycle || 'month',
        status: data.status ?? 1,
        sort_order: data.sort_order ?? 0,
        product_ids: (data.products || []).map((item: Record<string, any>) => item.product_id),
        prices: [],
        entitlements: (data.entitlements || []).map((item: Record<string, any>) => ({
          entitlement_id: item.entitlement_id,
          limit_value: item.limit_value ?? 0,
          limit_mode: item.limit_mode || 'HARD',
          period: item.period || 'month',
          config: item.config ?? null
        })),
        credit_grants: []
      }
      existingPrices.value = data.prices || []
      existingCreditGrants.value = grants
    })
    .finally(() => {
      loading.value = false
    })
}

const addPrice = () => {
  formData.value.prices.push({
    price_code: '',
    amount_minor: 0,
    currency: 'CNY',
    trial_days: 0,
    billing_cycle: formData.value.billing_cycle || 'month',
    status: 1
  })
}

const removePrice = (index: number) => {
  formData.value.prices.splice(index, 1)
}

const addEntitlement = () => {
  formData.value.entitlements.push({
    entitlement_id: '',
    limit_value: 0,
    limit_mode: 'HARD',
    period: 'month',
    config: null
  })
}

const removeEntitlement = (index: number) => {
  formData.value.entitlements.splice(index, 1)
}

const addCreditGrant = () => {
  formData.value.credit_grants.push({
    product_id: '',
    rule_code: '',
    credits: 0,
    grant_timing: 'ON_SUBSCRIBE',
    grant_cycle: 'ONCE',
    validity_days: undefined
  })
}

const removeCreditGrant = (index: number) => {
  formData.value.credit_grants.splice(index, 1)
}

const buildPayload = () => {
  const prices = formData.value.prices
    .filter(price => price.price_code)
    .map(price => ({
      price_code: price.price_code,
      billing_cycle: price.billing_cycle || formData.value.billing_cycle,
      amount_minor: Number(price.amount_minor || 0),
      currency: (price.currency || 'CNY').toUpperCase(),
      trial_days: Number(price.trial_days || 0),
      status: price.status ?? 1
    }))

  const entitlements = formData.value.entitlements
    .filter(item => item.entitlement_id)
    .map(item => ({
      entitlement_id: item.entitlement_id,
      limit_value: Number(item.limit_value || 0),
      limit_mode: item.limit_mode || 'HARD',
      period: item.period || 'month',
      ...(item.config ? { config: item.config } : {})
    }))

  const creditGrants = formData.value.credit_grants
    .filter(grant => grant.product_id && grant.rule_code)
    .map(grant => ({
      product_id: grant.product_id,
      rule_code: grant.rule_code,
      credits: Number(grant.credits || 0),
      grant_timing: grant.grant_timing || 'ON_SUBSCRIBE',
      grant_cycle: grant.grant_cycle || 'ONCE',
      ...(grant.validity_days ? { validity_days: Number(grant.validity_days) } : {})
    }))

  return {
    plan_code: formData.value.plan_code.trim(),
    plan_name: formData.value.plan_name.trim(),
    description: formData.value.description || null,
    plan_type: formData.value.plan_type || null,
    billing_cycle: formData.value.billing_cycle,
    status: formData.value.status,
    sort_order: Number(formData.value.sort_order || 0),
    product_ids: formData.value.product_ids,
    prices,
    entitlements,
    credit_grants: creditGrants
  }
}

const submit = () => {
  formRef.value?.validate(valid => {
    if (!valid || !props.api) return

    submitting.value = true
    const request = props.primary
      ? http.put(`${props.api}/${props.primary}`, buildPayload())
      : http.post(props.api, buildPayload())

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
  loadOptions()
  load()
})
</script>
