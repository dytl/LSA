<template>
  <el-form ref="formRef" :model="formData" label-width="130px" class="pr-4">
    <el-form-item
      label="产品 ULID"
      prop="product_id"
      :rules="[
        { required: true, message: '请填写产品 ULID', trigger: 'blur' },
        { len: 26, message: 'ULID 长度为 26 个字符', trigger: 'blur' }
      ]"
    >
      <el-input v-model="formData.product_id" maxlength="26" placeholder="products.ulid" />
    </el-form-item>
    <el-form-item
      label="租户 ULID"
      prop="tenant_id"
      :rules="[
        { required: true, message: '请填写租户 ULID', trigger: 'blur' },
        { len: 26, message: 'ULID 长度为 26 个字符', trigger: 'blur' }
      ]"
    >
      <el-input v-model="formData.tenant_id" maxlength="26" placeholder="tenants.ulid" />
    </el-form-item>
    <el-form-item
      label="用户 ULID"
      prop="user_id"
      :rules="[
        { required: true, message: '请填写用户 ULID', trigger: 'blur' },
        { len: 26, message: 'ULID 长度为 26 个字符', trigger: 'blur' }
      ]"
    >
      <el-input v-model="formData.user_id" maxlength="26" placeholder="users.ulid" />
    </el-form-item>
    <el-form-item
      label="外部用户 ID"
      prop="external_user_id"
      :rules="[
        { required: true, message: '请填写外部用户 ID', trigger: 'blur' },
        { max: 100, message: '长度不能超过 100 个字符', trigger: 'blur' }
      ]"
    >
      <el-input v-model="formData.external_user_id" maxlength="100" placeholder="产品侧用户唯一标识" />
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
import { inject, ref } from 'vue'

const props = defineProps<{
  api?: string
}>()

const formRef = ref<FormInstance>()
const submitting = ref(false)
const formData = ref<Record<string, any>>({
  product_id: '',
  tenant_id: '',
  user_id: '',
  external_user_id: '',
  status: 1
})

const closeDialog = inject('closeDialog') as (reset?: boolean) => void

const submit = () => {
  formRef.value?.validate(valid => {
    if (!valid || !props.api) return

    submitting.value = true
    http
      .post(props.api, formData.value)
      .then((r: any) => {
        Message.success(r.data.message)
        closeDialog()
      })
      .finally(() => {
        submitting.value = false
      })
  })
}
</script>
