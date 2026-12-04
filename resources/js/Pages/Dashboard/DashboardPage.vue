<script lang="ts" setup>
import { computed, watch } from 'vue'
import { Head, router, usePoll } from '@inertiajs/vue3'
import AppChart from '@/Components/Core/AppChart.vue'
import AppStatCard from '@/Components/Core/AppStatCard.vue'
import ServerAddonTrashCard from '@/Components/Server/ServerAddonTrashCard.vue'
import ServerAddonsCard from '@/Components/Server/ServerAddonsCard.vue'
import ServerBackupsCard from '@/Components/Server/ServerBackupsCard.vue'
import ServerGameCard from '@/Components/Server/ServerGameCard.vue'
import ServerMessageCard from '@/Components/Server/ServerMessageCard.vue'
import ServerOperationCard from '@/Components/Server/ServerOperationCard.vue'
import ServerStatusCard from '@/Components/Server/ServerStatusCard.vue'
import ServerVersionCard from '@/Components/Server/ServerVersionCard.vue'
import ServerWorldTrashCard from '@/Components/Server/ServerWorldTrashCard.vue'
import ServerWorldsCard from '@/Components/Server/ServerWorldsCard.vue'
import useAuth from '@/composables/useAuth'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import type { ChartSeries } from '@/types/chart'
import type { DashboardStats } from '@/types/dashboard'
import type {
  Addon,
  Backup,
  DailyActivity,
  GameSettings,
  ServerOperation,
  ServerStatus,
  ServerUpgradeState,
  TrashedAddon,
  TrashedWorld,
  World,
} from '@/types/server'

/**
 * All are deferred: they are undefined until the backend gives them. The statistics are never given to the users
 * that are not admins; the status of the server is for everybody, and it is polled with what only the admins get
 * to manage the server: its upgrade, its worlds and their trash, the addons and their trash, the settings of the game and the last switch of world or restore (null when there was none).
 */
type Props = {
  server?: ServerStatus
  upgrade?: ServerUpgradeState
  operation?: ServerOperation | null
  worlds?: World[]
  trash?: TrashedWorld[]
  addons?: Addon[]
  addonTrash?: TrashedAddon[]
  settings?: GameSettings
  backups?: Backup[]
  stats?: DashboardStats
  hoursByDay?: DailyActivity
  /** The largest .mcworld the panel takes, in megabytes, and the days a world stays in the trash: for the admins */
  worldLimits?: { importMax: number; trashDays: number }
}

// The backend keeps the status for 15 seconds (minecraft.status_ttl): often enough to follow an upgrade
const SERVER_POLL_INTERVAL = 10_000

const props = defineProps<Props>()

const { isAdmin } = useAuth()

// A poll that fails (the panel is being deployed, 503) leaves the page as it is: the next one will tell
usePoll(SERVER_POLL_INTERVAL, {
  only: [
    'server',
    'upgrade',
    'operation',
    'worlds',
    'trash',
    'addons',
    'addonTrash',
    'settings',
    'backups',
  ],
  onHttpException: () => false,
})

const isActive = (status?: string) =>
  status === 'pending' || status === 'running'

// The statistics are not polled: they are asked again when an operation ends, as a switch of world changes
// the size of the current one
watch(
  () => isActive(props.operation?.status),
  (active, wasActive) => {
    if (wasActive && !active) router.reload({ only: ['stats'] })
  }
)

// Only one upgrade, switch of world or restore at a time
const busy = computed(
  () =>
    isActive(props.upgrade?.lastUpgrade?.status) ||
    isActive(props.operation?.status)
)

// The hours played: 12.5 h
const hours = (value: number) => `${Formatter.number(value)} h`

const dayLabels = computed(() =>
  props.hoursByDay?.days.map((day) => Formatter.day(day))
)
// Nobody played in those days: no series, so the chart says there is no data
const dailyHours = computed<ChartSeries[] | undefined>(() =>
  props.hoursByDay?.players.map(({ name, hours }) => ({
    label: name ?? Translator.tl('hours_played'),
    data: hours,
  }))
)
</script>
<template>
  <div>
    <Head :title="Translator.tl('dashboard')" />
    <div class="flex flex-col gap-6 pb-6">
      <ServerStatusCard :server="server" />
      <ServerMessageCard v-if="isAdmin" :disabled="!server?.online" />
      <ServerOperationCard v-if="isAdmin && operation" :operation="operation" />
      <ServerVersionCard v-if="isAdmin" :versions="upgrade" can-upgrade />
      <ServerGameCard
        v-if="isAdmin"
        :settings="settings"
        can-edit
        :busy="busy"
      />
      <template v-if="isAdmin">
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <AppStatCard
            block="stone"
            :label="Translator.tl('total_users')"
            :value="stats?.users"
            icon="group"
          />
          <AppStatCard
            block="stone"
            :label="Translator.tl('hours_this_month')"
            :value="stats?.hoursThisMonth"
            :formatter="hours"
            icon="schedule"
          />
          <AppStatCard
            block="stone"
            :label="Translator.tl('sessions_this_month')"
            :value="stats?.sessionsThisMonth"
            icon="sports_esports"
          />
          <AppStatCard
            block="stone"
            :label="Translator.tl('current_world_size')"
            :value="stats?.worldSize"
            :formatter="Formatter.bytes"
            icon="public"
          />
        </section>
        <AppChart
          block="gold_ore"
          type="bar"
          :title="Translator.tl('hours_played_per_day')"
          :description="Translator.tl('last_30_days')"
          :labels="dayLabels"
          :series="dailyHours"
          icon="bar_chart"
        />
        <ServerWorldsCard
          :worlds="worlds"
          can-manage
          :busy="busy"
          :import-max="worldLimits?.importMax"
          :trash-days="worldLimits?.trashDays"
          :addons="addons"
        />
        <ServerWorldTrashCard :worlds="trash" :busy="busy" />
        <ServerAddonsCard
          :addons="addons"
          :worlds="worlds"
          :busy="busy"
          :import-max="worldLimits?.importMax"
          :trash-days="worldLimits?.trashDays"
        />
        <ServerAddonTrashCard
          v-if="addonTrash?.length"
          :addons="addonTrash"
          :installed="addons"
          :busy="busy"
        />
      </template>
      <ServerBackupsCard
        :backups="backups"
        :can-restore="isAdmin"
        :busy="busy"
      />
    </div>
  </div>
</template>
