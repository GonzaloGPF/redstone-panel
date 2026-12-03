<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import { computed } from 'vue'
import AppCard from '@/Components/Core/AppCard.vue'
import AppBlockCube from '@/Components/Core/AppBlockCube.vue'
import { blockOfWorld } from '@/objects/Blocks'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import type { ServerStatus } from '@/types/server'

type Props = {
  /** A skeleton takes its place while it is undefined (the server is still being asked). */
  server?: ServerStatus
}

const props = defineProps<Props>()

/** The game mode in words, when there is a translation for it */
function gameMode(mode: string | null): string | null {
  if (!mode) return null

  const key = `labels.game_modes.${mode.toLowerCase()}`

  return Translator.te(key) ? Translator.t(key) : mode
}

const state = computed(() => {
  if (!props.server) return 'loading'

  return props.server.online ? 'online' : 'offline'
})

/** The block of the world being played; bedrock while the server is offline or still being asked */
const block = computed(() =>
  props.server?.online && props.server.world
    ? blockOfWorld(props.server.world)
    : 'bedrock'
)

const fields = computed(() => {
  const server = props.server
  if (!server?.online) return []

  return [
    {
      label: Translator.tl('players'),
      value: `${server.players ?? 0} / ${server.maxPlayers ?? 0}`,
    },
    { label: Translator.tl('version'), value: server.version ?? '-' },
    {
      label: Translator.tl('started'),
      value: server.startedAt
        ? Translator.tl('time_ago', {
            time: Formatter.date(server.startedAt, true),
          })
        : '-',
    },
    {
      label: Translator.tl('world'),
      value: [server.world, gameMode(server.gameMode)]
        .filter(Boolean)
        .join(' · '),
    },
  ]
})
</script>
<template>
  <AppCard
    block="grass"
    :title="Translator.tl('server_status')"
    icon="dns"
    data-server-status
    :data-state="state"
  >
    <div class="flex items-center gap-4">
      <AppBlockCube
        :block="block"
        :title="server?.online ? (server.world ?? undefined) : undefined"
        :class="[
          'size-16 shrink-0',
          { 'motion-safe:animate-pulse': state === 'loading' },
        ]"
        :data-state="state"
        data-world-block
      />
      <div class="flex min-w-0 flex-col gap-2">
        <template v-if="server">
          <div class="flex flex-wrap items-center gap-2">
            <Tag
              :severity="server.online ? 'success' : 'danger'"
              :value="Translator.tl(server.online ? 'online' : 'offline')"
            />
            <Tag
              severity="secondary"
              :value="Translator.tl(`editions.${server.edition}`)"
              data-server-edition
            />
            <span
              v-if="server.motd"
              class="truncate text-lg font-semibold"
              v-text="server.motd"
            />
          </div>
          <span
            v-if="server.address"
            class="text-sm text-muted-color"
            v-text="server.address"
          />
        </template>
        <template v-else>
          <Skeleton width="10rem" height="1.75rem" />
          <Skeleton width="8rem" height="1rem" />
        </template>
      </div>
    </div>
    <dl v-if="fields.length" class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
      <div v-for="field in fields" :key="field.label" data-server-field>
        <dt class="text-sm text-muted-color" v-text="field.label" />
        <dd class="text-xl font-semibold" v-text="field.value" />
      </div>
    </dl>
    <p
      v-else-if="server"
      class="mt-4 text-muted-color"
      v-text="Translator.tl('server_unreachable')"
    />
    <template v-if="server" #footer>
      <span
        class="text-xs text-muted-color"
        v-text="
          Translator.tl('checked_at', {
            time: Formatter.timeFormat(server.checkedAt),
          })
        "
      />
    </template>
  </AppCard>
</template>
