<script lang="ts" setup>
import { computed } from 'vue'
import { Head, usePoll } from '@inertiajs/vue3'
import AppChart from '@/Components/Core/AppChart.vue'
import AppStatCard from '@/Components/Core/AppStatCard.vue'
import ServerBackupsCard from '@/Components/Server/ServerBackupsCard.vue'
import ServerStatusCard from '@/Components/Server/ServerStatusCard.vue'
import ServerVersionCard from '@/Components/Server/ServerVersionCard.vue'
import useAuth from '@/composables/useAuth'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import type { ChartSeries } from '@/types/chart'
import type { DashboardStats, MonthlyTotal } from '@/types/dashboard'
import type { Backup, ServerStatus, ServerUpgradeState } from '@/types/server'

/**
 * All are deferred: they are undefined until the backend gives them. The statistics are never given to the users
 * that are not admins; the status of the server is for everybody, and it is polled with the upgrade of the server,
 * which only the admins get.
 */
type Props = {
  server?: ServerStatus
  upgrade?: ServerUpgradeState
  backups?: Backup[]
  stats?: DashboardStats
  usersByMonth?: MonthlyTotal[]
}

// The backend keeps the status for 15 seconds (minecraft.status_ttl): often enough to follow an upgrade
const SERVER_POLL_INTERVAL = 10_000

const props = defineProps<Props>()

const { isAdmin } = useAuth()

usePoll(SERVER_POLL_INTERVAL, { only: ['server', 'upgrade'] })

// The hours played: 12.5 h
const hours = (value: number) => `${Formatter.number(value)} h`

const monthLabels = computed(() =>
  props.usersByMonth?.map(({ month }) => Formatter.month(month))
)
const newUsers = computed<ChartSeries[] | undefined>(
  () =>
    props.usersByMonth && [
      {
        label: Translator.tl('new_users'),
        data: props.usersByMonth.map(({ total }) => total),
      },
    ]
)
</script>
<template>
  <div>
    <Head :title="Translator.tl('dashboard')" />
    <div class="flex flex-col gap-6 pb-6">
      <ServerStatusCard :server="server" />
      <ServerVersionCard v-if="isAdmin" :versions="upgrade" can-upgrade />
      <ServerBackupsCard :backups="backups" />
      <template v-if="isAdmin">
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <AppStatCard
            :label="Translator.tl('total_users')"
            :value="stats?.users"
            icon="group"
          />
          <AppStatCard
            :label="Translator.tl('hours_this_month')"
            :value="stats?.hoursThisMonth"
            :formatter="hours"
            icon="schedule"
          />
          <AppStatCard
            :label="Translator.tl('sessions_this_month')"
            :value="stats?.sessionsThisMonth"
            icon="sports_esports"
          />
          <AppStatCard
            :label="Translator.tl('current_world_size')"
            :value="stats?.worldSize"
            :formatter="Formatter.bytes"
            icon="public"
          />
        </section>
        <AppChart
          type="line"
          :title="Translator.tl('new_users_per_month')"
          :description="Translator.tl('last_12_months')"
          :labels="monthLabels"
          :series="newUsers"
          icon="show_chart"
        />
      </template>
    </div>
  </div>
</template>
