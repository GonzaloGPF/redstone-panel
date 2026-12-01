<script setup lang="ts">
import { Head, usePage, usePoll } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppChart from '@/Components/Core/AppChart.vue'
import AppLogoMark from '@/Components/Core/AppLogoMark.vue'
import ServerBackupsCard from '@/Components/Server/ServerBackupsCard.vue'
import ServerGameCard from '@/Components/Server/ServerGameCard.vue'
import ServerPlayersCard from '@/Components/Server/ServerPlayersCard.vue'
import ServerStatusCard from '@/Components/Server/ServerStatusCard.vue'
import ServerVersionCard from '@/Components/Server/ServerVersionCard.vue'
import ServerWorldsCard from '@/Components/Server/ServerWorldsCard.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import type { ChartSeries } from '@/types/chart'
import type {
  PlayerActivity,
  ServerOverview,
  ServerStatus,
} from '@/types/server'

/** The server and its overview are deferred: undefined until the backend gives them, and then polled */
type Props = {
  server?: ServerStatus
  overview?: ServerOverview
  /** Deferred too, but not polled: it changes slowly */
  activity?: PlayerActivity
  canUpgrade: boolean
}

// The status is kept for 15 seconds in the backend: asking more often gives nothing new
const POLL_INTERVAL = 10_000

const props = defineProps<Props>()
const page = usePage()

usePoll(POLL_INTERVAL, { only: ['server', 'overview'] })

const activityMonths = computed(() =>
  props.activity?.months.map((month) => Formatter.month(month))
)
// Nobody played in those months: no series, so the chart says there is no data
const activitySeries = computed<ChartSeries[] | undefined>(() =>
  props.activity?.players.map(({ name, hours }) => ({
    label: name ?? Translator.tl('hours_played'),
    data: hours,
  }))
)

const state = computed(() => {
  if (!props.server) return 'loading'

  return props.server.online ? 'online' : 'offline'
})
</script>
<template>
  <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 py-6">
    <Head :title="Translator.tl('home')" />
    <header
      class="flex flex-col items-center gap-4 text-center sm:flex-row sm:text-left"
    >
      <AppLogoMark
        :state="state"
        :title="page.props.appName"
        class="size-20 shrink-0"
      />
      <div class="flex flex-col gap-1">
        <h1
          class="text-3xl font-bold md:text-4xl"
          v-text="page.props.appName"
        />
        <p
          class="text-muted-color"
          data-tagline
          v-text="Translator.tl('tagline')"
        />
      </div>
    </header>
    <ServerStatusCard :server="server" />
    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
      <ServerVersionCard :overview="overview" :can-upgrade="canUpgrade" />
      <ServerGameCard :settings="overview?.settings" />
    </div>
    <ServerPlayersCard :players="overview?.players" />
    <AppChart
      type="bar"
      :title="Translator.tl('hours_played_per_month')"
      :description="Translator.tl('last_12_months')"
      :labels="activityMonths"
      :series="activitySeries"
      icon="bar_chart"
      data-activity-chart
    />
    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
      <ServerWorldsCard :worlds="overview?.worlds" />
      <ServerBackupsCard :backups="overview?.backups" />
    </div>
  </div>
</template>
