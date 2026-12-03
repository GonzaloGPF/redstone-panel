<script setup lang="ts">
import Skeleton from 'primevue/skeleton'
import { computed } from 'vue'
import AppCard from '@/Components/Core/AppCard.vue'
import { Translator } from '@/objects/Translator'
import type { GameSettings } from '@/types/server'

type Props = {
  /** Skeletons take their place while it is undefined */
  settings?: GameSettings
}

const props = defineProps<Props>()

/** The value of a setting in words, when there is a translation for it */
function named(group: string, value: string | null): string {
  if (!value) return '-'

  const key = `labels.${group}.${value}`

  return Translator.te(key) ? Translator.t(key) : value
}

const fields = computed(() => {
  const settings = props.settings
  if (!settings) return []

  return [
    {
      label: Translator.tl('game_mode'),
      value: named('game_modes', settings.gameMode),
    },
    {
      label: Translator.tl('difficulty'),
      value: named('difficulties', settings.difficulty),
    },
    {
      label: Translator.tl('max_players'),
      value: settings.maxPlayers ?? '-',
    },
    {
      label: Translator.tl('cheats'),
      value:
        settings.allowCheats === null
          ? '-'
          : Translator.tl(settings.allowCheats ? 'allowed' : 'not_allowed'),
    },
    {
      label: Translator.tl('view_distance'),
      value:
        settings.viewDistance === null
          ? '-'
          : Translator.tl('chunks', { count: settings.viewDistance }),
    },
  ]
})
</script>
<template>
  <AppCard
    block="cobblestone"
    :title="Translator.tl('game')"
    icon="sports_esports"
    data-server-game
  >
    <dl v-if="settings" class="grid grid-cols-2 gap-4">
      <div v-for="field in fields" :key="field.label" data-game-field>
        <dt class="text-sm text-muted-color" v-text="field.label" />
        <dd class="text-lg font-semibold" v-text="field.value" />
      </div>
    </dl>
    <div v-else class="grid grid-cols-2 gap-4">
      <Skeleton v-for="index in 4" :key="index" height="2.5rem" />
    </div>
  </AppCard>
</template>
