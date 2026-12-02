<template>
  <div v-loading="loading" class="pr-5 pb-5 pl-5 pt-5 bg-white dark:bg-regal-dark">
    <div class="flex items-center justify-between mb-4">
      <div class="text-base font-medium">运营统计</div>
      <el-button size="small" @click="load">刷新</el-button>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
      <el-card v-for="card in cards" :key="card.title" shadow="never">
        <div class="text-sm text-slate-500 mb-2">{{ card.title }}</div>
        <div class="flex flex-wrap gap-x-6 gap-y-2">
          <div v-for="item in card.items" :key="item.label">
            <div class="text-xs text-slate-400">{{ item.label }}</div>
            <div class="text-lg font-semibold">{{ item.value }}</div>
          </div>
        </div>
      </el-card>
    </div>
  </div>
</template>

<script lang="ts" setup>
import http from '@/support/http'
import { computed, onMounted, ref } from 'vue'

const loading = ref(false)
const overview = ref<Record<string, any>>({})

const load = () => {
  loading.value = true
  http
    .get('statistics/overview')
    .then(r => {
      overview.value = r.data.data || {}
    })
    .finally(() => {
      loading.value = false
    })
}

const cards = computed(() => {
  const data = overview.value

  return [
    {
      title: '产品与租户',
      items: [
        { label: '产品总数', value: data.products?.total ?? 0 },
        { label: '启用产品', value: data.products?.active ?? 0 },
        { label: '租户总数', value: data.tenants?.total ?? 0 },
        { label: '活跃订阅', value: data.subscriptions?.active ?? 0 }
      ]
    },
    {
      title: '钱包余额',
      items: [
        { label: '钱包数', value: data.wallets?.count ?? 0 },
        { label: '总余额', value: data.wallets?.total_balance ?? 0 },
        { label: '冻结余额', value: data.wallets?.frozen_balance ?? 0 },
        { label: '可用余额', value: data.wallets?.available_balance ?? 0 }
      ]
    },
    {
      title: '订单',
      items: [
        { label: '待支付', value: data.orders?.pending_payment ?? 0 },
        { label: '已履约', value: data.orders?.fulfilled ?? 0 },
        { label: '已退款', value: data.orders?.refunded ?? 0 },
        { label: '退款金额（分）', value: data.orders?.refunded_amount_minor ?? 0 }
      ]
    },
    {
      title: '预扣与结算',
      items: [
        { label: '预扣中', value: data.reservations?.reserved ?? 0 },
        { label: '待补扣', value: data.reservations?.awaiting_topup ?? 0 },
        { label: '待核查', value: data.reservations?.review_required ?? 0 },
        { label: '今日结算', value: data.settlements?.today_count ?? 0 },
        { label: '今日实际积分', value: data.settlements?.today_actual_credits ?? 0 }
      ]
    },
    {
      title: '今日积分',
      items: [
        { label: '发放', value: data.credits?.today_granted ?? 0 },
        { label: '消费', value: data.credits?.today_consumed ?? 0 }
      ]
    },
    {
      title: 'Webhook',
      items: [
        { label: '启用端点', value: data.webhooks?.active_endpoints ?? 0 },
        { label: '失败投递', value: data.webhooks?.failed_deliveries ?? 0 }
      ]
    }
  ]
})

onMounted(load)
</script>
