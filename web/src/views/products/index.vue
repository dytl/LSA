<template>
  <div>
    <catch-table
      ref="tableRef"
      :columns="columns"
      :api="api"
      primary-name="ulid"
      :search-form="searchForm"
      dialog-width="620px"
    >
      <template #status="scope">
        <el-tag :type="scope.row.status === 1 ? 'success' : 'info'" size="small">
          {{ scope.row.status === 1 ? '启用' : '停用' }}
        </el-tag>
      </template>
      <template #operate="scope">
        <el-button link type="primary" @click="editProduct(scope.row)">编辑</el-button>
        <el-button link type="primary" @click="openCredentials(scope.row)">凭证</el-button>
        <el-button link type="danger" @click="removeProduct(scope.row)">删除</el-button>
      </template>
      <template #dialog="row">
        <ProductForm :primary="row?.ulid" :api="api" />
      </template>
    </catch-table>

    <el-drawer v-model="credentialVisible" :title="drawerTitle" size="70%" destroy-on-close>
      <div class="flex items-center justify-between mb-4">
        <div class="text-sm text-slate-500 dark:text-slate-400">
          凭证 Secret 仅在签发或轮换时展示一次，请及时妥善保存。
        </div>
        <el-button type="primary" @click="openIssue">签发凭证</el-button>
      </div>
      <el-table v-loading="credentialLoading" :data="credentials" border>
        <el-table-column prop="key_id" label="Key ID" min-width="220" />
        <el-table-column prop="environment" label="环境" width="90" />
        <el-table-column label="状态" width="110">
          <template #default="scope">
            <el-tag :type="statusType(scope.row.status)" size="small">
              {{ statusLabel(scope.row.status) }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="权限范围" min-width="180">
          <template #default="scope">
            <template v-if="scope.row.scopes?.length">
              <el-tag v-for="item in scope.row.scopes" :key="item" size="small" class="mr-1 mb-1">
                {{ item }}
              </el-tag>
            </template>
            <span v-else>-</span>
          </template>
        </el-table-column>
        <el-table-column prop="valid_from" label="生效时间" width="180" />
        <el-table-column prop="expires_at" label="过期时间" width="180" />
        <el-table-column prop="last_used_at" label="最近使用" width="180" />
        <el-table-column label="操作" width="200" fixed="right">
          <template #default="scope">
            <el-button
              v-if="isUsable(scope.row.status)"
              link
              type="primary"
              @click="rotateCredential(scope.row)"
            >
              轮换
            </el-button>
            <el-button
              v-if="isUsable(scope.row.status)"
              link
              type="warning"
              @click="disableCredential(scope.row)"
            >
              停用
            </el-button>
            <el-button
              v-if="scope.row.status !== 'REVOKED'"
              link
              type="danger"
              @click="revokeCredential(scope.row)"
            >
              吊销
            </el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-drawer>

    <el-dialog v-model="issueVisible" title="签发凭证" width="520px" append-to-body destroy-on-close>
      <el-form ref="issueFormRef" :model="issueForm" label-width="100px">
        <el-form-item label="环境" prop="environment">
          <el-radio-group v-model="issueForm.environment">
            <el-radio value="live">正式</el-radio>
            <el-radio value="test">测试</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item label="权限范围" prop="scopes">
          <el-select
            v-model="issueForm.scopes"
            multiple
            filterable
            allow-create
            default-first-option
            class="w-full"
            placeholder="输入后回车添加，可留空"
          />
        </el-form-item>
        <el-form-item label="过期时间" prop="expires_at">
          <el-date-picker
            v-model="issueForm.expires_at"
            type="datetime"
            class="w-full"
            value-format="YYYY-MM-DD HH:mm:ss"
            placeholder="留空表示长期有效"
          />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="issueVisible = false">取消</el-button>
        <el-button type="primary" :loading="issueLoading" @click="submitIssue">签发</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import Message from '@/support/message'
import { ElMessageBox, type FormInstance } from 'element-plus'
import { computed, ref } from 'vue'
import ProductForm from './form/create.vue'

const api = 'products'
const tableRef = ref()

const columns = [
  { label: '产品编码', prop: 'product_code', width: 180 },
  { label: '产品名称', prop: 'product_name', 'min-width': 180 },
  { label: '状态', prop: 'status', slot: 'status', width: 90 },
  { label: '创建时间', prop: 'created_at', width: 190 },
  { type: 'operate', label: '操作', width: 220, update: false, destroy: false }
]

const searchForm = [
  { type: 'input', label: '产品编码', name: 'product_code' },
  { type: 'input', label: '产品名称', name: 'product_name' },
  {
    type: 'select',
    label: '状态',
    name: 'status',
    options: [
      { label: '启用', value: 1 },
      { label: '停用', value: 2 }
    ]
  }
]

const editProduct = (row: Record<string, any>) => {
  tableRef.value?.openDialog(row, '编辑产品')
}

const removeProduct = (row: Record<string, any>) => {
  tableRef.value?.del(api, row.ulid)
}

const credentialVisible = ref(false)
const credentialLoading = ref(false)
const currentProduct = ref<Record<string, any> | null>(null)
const credentials = ref<Record<string, any>[]>([])

const drawerTitle = computed(() => {
  const name = currentProduct.value?.product_name
  return name ? `凭证管理 - ${name}` : '凭证管理'
})

const openCredentials = (row: Record<string, any>) => {
  currentProduct.value = row
  credentialVisible.value = true
  loadCredentials()
}

const loadCredentials = () => {
  if (!currentProduct.value?.ulid) return

  credentialLoading.value = true
  http
    .get(`${api}/${currentProduct.value.ulid}/credentials`)
    .then(r => {
      credentials.value = r.data.data || []
    })
    .finally(() => {
      credentialLoading.value = false
    })
}

const statusType = (status: string) => {
  if (status === 'ACTIVE') return 'success'
  if (status === 'ROTATING') return 'warning'
  if (status === 'REVOKED') return 'danger'
  return 'info'
}

const statusLabel = (status: string) => {
  const labels: Record<string, string> = {
    ACTIVE: '生效',
    ROTATING: '轮换中',
    DISABLED: '停用',
    REVOKED: '已吊销',
    EXPIRED: '已过期'
  }

  return labels[status] || status
}

const isUsable = (status: string) => status === 'ACTIVE' || status === 'ROTATING'

const showSecret = (secret?: string) => {
  if (!secret) return

  ElMessageBox.alert(secret, 'Secret 仅展示一次，请立即保存', {
    confirmButtonText: '已保存',
    customClass: 'message-box'
  })
}

const issueVisible = ref(false)
const issueLoading = ref(false)
const issueFormRef = ref<FormInstance>()
const issueForm = ref<{ environment: string; scopes: string[]; expires_at: string }>({
  environment: 'live',
  scopes: [],
  expires_at: ''
})

const openIssue = () => {
  issueForm.value = { environment: 'live', scopes: [], expires_at: '' }
  issueVisible.value = true
}

const submitIssue = () => {
  issueFormRef.value?.validate(valid => {
    if (!valid || !currentProduct.value?.ulid) return

    const payload: Record<string, any> = {
      environment: issueForm.value.environment,
      scopes: issueForm.value.scopes
    }

    if (issueForm.value.expires_at) {
      payload.expires_at = issueForm.value.expires_at
    }

    issueLoading.value = true
    http
      .post(`${api}/${currentProduct.value.ulid}/credentials`, payload)
      .then(r => {
        Message.success(r.data.message)
        issueVisible.value = false
        showSecret(r.data.data?.secret)
        loadCredentials()
      })
      .finally(() => {
        issueLoading.value = false
      })
  })
}

const rotateCredential = (row: Record<string, any>) => {
  ElMessageBox.confirm('轮换后新 Secret 仅展示一次，旧凭证将进入轮换过渡期，确定继续吗？', '提示', {
    type: 'warning'
  }).then(() => {
    http
      .post(`${api}/${currentProduct.value?.ulid}/credentials/${row.ulid}/rotate`)
      .then(r => {
        Message.success(r.data.message)
        showSecret(r.data.data?.secret)
        loadCredentials()
      })
  })
}

const disableCredential = (row: Record<string, any>) => {
  ElMessageBox.confirm('停用后该凭证将无法用于验签，确定继续吗？', '提示', {
    type: 'warning'
  }).then(() => {
    http
      .post(`${api}/${currentProduct.value?.ulid}/credentials/${row.ulid}/disable`)
      .then(r => {
        Message.success(r.data.message)
        loadCredentials()
      })
  })
}

const revokeCredential = (row: Record<string, any>) => {
  ElMessageBox.confirm('吊销后该凭证将永久失效，且不可恢复，确定继续吗？', '提示', {
    type: 'warning'
  }).then(() => {
    http
      .post(`${api}/${currentProduct.value?.ulid}/credentials/${row.ulid}/revoke`)
      .then(r => {
        Message.success(r.data.message)
        loadCredentials()
      })
  })
}
</script>
