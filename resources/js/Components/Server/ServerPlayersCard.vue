<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import AppCard from '@/Components/Core/AppCard.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import type { Players } from '@/types/server'

type Props = {
  /** Skeletons take their place while it is undefined */
  players?: Players
}

defineProps<Props>()

function playtime(seconds: number): string {
  return Translator.tl('played_time', {
    hours: Math.floor(seconds / 3600),
    minutes: Math.floor((seconds % 3600) / 60),
  })
}
</script>
<template>
  <AppCard
    block="oak_planks"
    :title="Translator.tl('players_title')"
    icon="groups"
    data-server-players
  >
    <div v-if="players" class="flex flex-col gap-4">
      <dl class="grid grid-cols-2 gap-4">
        <div>
          <dt
            class="text-sm text-muted-color"
            v-text="Translator.tl('have_played')"
          />
          <dd
            class="text-3xl font-semibold"
            data-players-total
            v-text="players.total"
          />
        </div>
        <div>
          <dt
            class="text-sm text-muted-color"
            v-text="Translator.tl('playing_now')"
          />
          <dd
            class="text-3xl font-semibold"
            data-players-online
            v-text="players.online"
          />
        </div>
      </dl>
      <ul
        v-if="players.list?.length"
        class="flex flex-col divide-y divide-surface-200 dark:divide-surface-700"
      >
        <li
          v-for="player in players.list"
          :key="player.name"
          class="flex flex-wrap items-center gap-x-3 gap-y-1 py-3 last:pb-0"
          data-player
        >
          <span class="font-semibold" v-text="player.name" />
          <Tag
            v-if="player.online"
            severity="success"
            :value="Translator.tl('playing')"
          />
          <span
            class="ml-auto text-sm"
            data-playtime
            v-text="playtime(player.playtime)"
          />
          <span
            v-if="player.lastSeenAt && !player.online"
            class="w-full text-xs text-muted-color"
            v-text="
              Translator.tl('last_seen', {
                time: Formatter.date(player.lastSeenAt, true),
              })
            "
          />
        </li>
      </ul>
      <p
        v-else-if="players.list"
        class="text-muted-color"
        v-text="Translator.tl('no_players')"
      />
    </div>
    <div v-else class="grid grid-cols-2 gap-4">
      <Skeleton height="3rem" />
      <Skeleton height="3rem" />
    </div>
  </AppCard>
</template>
