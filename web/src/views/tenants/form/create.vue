<template>
  <el-form ref="formRef" :model="formData" label-width="110px" v-loading="loading" class="pr-4">
    <el-form-item
      label="租户编码"
      prop="tenant_code"
      :rules="[
        { required: true, message: '请填写租户编码', trigger: 'blur' },
        { pattern: /^[A-Za-z0-9_-]+$/, message: '仅支持字母、数字、下划线和中划线', trigger: 'blur' },
        { max: 64, message: '长度不能超过 64 个字符', trigger: 'blur' }
      ]"
    >
      <el-input v-model="formData.tenant_code" maxlength="64" placeholder="如 lsa_demo" />
    </el-form-item>
    <el-form-item
      label="租户名称"
      prop="tenant_name"
      :rules="[
        { required: true, message: '请填写租户名称', trigger: 'blur' },
        { max: 190, message: '长度不能超过 190 个字符', trigger: 'blur' }
      ]"
    >
      <el-input v-model="formData.tenant_name" maxlength="190" placeholder="租户名称" />
    </el-form-item>
    <el-form-item label="租户类型" prop="tenant_type">
      <el-input v-model="formData.tenant_type" maxlength="32" placeholder="可选" />
    </el-form-item>
    <el-form-item label="联系人" prop="contact_name">
      <el-input v-model="formData.contact_name" maxlength="100" placeholder="可选" />
    </el-form-item>
    <el-form-item label="联系电话" prop="contact_phone">
      <el-input v-model="formData.contact_phone" maxlength="32" placeholder="可选" />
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

const formRef = ref<FormInstance>()
const loading = ref(false)
const submitting = ref(false)
const formData = ref<Record<string, any>>({
  tenant_code: '',
  tenant_name: '',
  tenant_type: '',
  contact_name: '',
  contact_phone: '',
  status: 1
})

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const load = () => {
  if (!props.primary || !props.api) return
  loading.value = true
  http
    .get(`${props.api}/${props.primary}`)
    .then(r => {
      const data = r.data.data || {}
      formData.value = {
        tenant_code: data.tenant_code ?? '',
        tenant_name: data.tenant_name ?? '',
        tenant_type: data.tenant_type ?? '',
        contact_name: data.contact_name ?? '',
        contact_phone: data.contact_phone ?? '',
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

    submitting.value = true
    const request = props.primary
      ? http.put(`${props.api}/${props.primary}`, formData.value)
      : http.post(props.api, formData.value)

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
