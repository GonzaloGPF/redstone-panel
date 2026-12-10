<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppChart from '@/Components/Core/AppChart.vue'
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
}

// The status is kept for 15 seconds in the backend: asking more often gives nothing new
const POLL_INTERVAL = 10_000

const props = defineProps<Props>()

// A poll that fails (the panel is being deployed, 503) leaves the page as it is: the next one will tell
usePoll(POLL_INTERVAL, {
  only: ['server', 'overview'],
  onHttpException: () => false,
})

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
</script>
<template>
  <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 py-6">
    <Head :title="Translator.tl('server')" />
    <ServerStatusCard :server="server" />
    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
      <ServerVersionCard :versions="overview" />
      <ServerGameCard :settings="overview?.settings" />
    </div>
    <ServerPlayersCard :players="overview?.players" />
    <AppChart
      block="gold_ore"
      type="bar"
      :title="Translator.tl('hours_played_per_month')"
      :description="Translator.tl('last_12_months')"
      :labels="activityMonths"
      :series="activitySeries"
      icon="bar_chart"
      data-activity-chart
    />
    <ServerWorldsCard :worlds="overview?.worlds" />
  </div>
</template>
