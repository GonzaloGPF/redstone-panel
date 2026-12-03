<script setup lang="ts">
import AppForm from '@/Components/Core/AppForm.vue'
import iBoolean from '@/Components/Inputs/iBoolean.vue'
import iNumber from '@/Components/Inputs/iNumber.vue'
import iSelect from '@/Components/Inputs/iSelect.vue'
import iText from '@/Components/Inputs/iText.vue'
import useForm from '@/composables/useForm'
import { Translator } from '@/objects/Translator'
import { useConfirm } from '@/stores/confirm'
import type { GameSettings } from '@/types/server'

/**
 * The settings of server.properties that the panel edits. Saving them restarts the server, after warning its players,
 * so it is confirmed first.
 */
const props = defineProps<{ settings: GameSettings }>()
const emit = defineEmits<{ success: []; cancel: [] }>()

const { showConfirm } = useConfirm()

const { form } = useForm({
  server_name: props.settings.serverName ?? '',
  game_mode: props.settings.gameMode ?? undefined,
  force_game_mode: props.settings.forceGameMode ?? false,
  difficulty: props.settings.difficulty ?? undefined,
  allow_cheats: props.settings.allowCheats ?? false,
  max_players: props.settings.maxPlayers ?? undefined,
  view_distance: props.settings.viewDistance ?? undefined,
  tick_distance: props.settings.tickDistance ?? undefined,
  player_idle_timeout: props.settings.playerIdleTimeout ?? undefined,
  default_player_permission_level:
    props.settings.defaultPlayerPermissionLevel ?? undefined,
  texturepack_required: props.settings.texturepackRequired ?? false,
  allow_list: props.settings.allowList ?? false,
})

const secondaryButton = {
  label: Translator.actionTitle('cancel'),
  text: true,
}

const onSubmit = async () => {
  const confirmed = await showConfirm(
    Translator.tl('settings_restart_confirm'),
    { okText: Translator.tl('save_and_restart') }
  )

  if (!confirmed) return

  form.put(route('server-settings.update'), {
    preserveScroll: true,
    onSuccess: () => emit('success'),
  })
}
</script>
<template>
  <AppForm
    :loading="form.processing"
    :label="Translator.tl('save_and_restart')"
    :secondary-button="secondaryButton"
    data-server-settings-form
    @submit="onSubmit"
    @secondary="emit('cancel')"
  >
    <iText
      v-model="form.server_name"
      :error="form.errors.server_name"
      name="server_name"
      required
      fluid
    />
    <div class="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
      <iSelect
        v-model="form.game_mode"
        :error="form.errors.game_mode"
        name="game_mode"
        src="game_modes"
        required
        fluid
      />
      <iSelect
        v-model="form.difficulty"
        :error="form.errors.difficulty"
        name="difficulty"
        src="difficulties"
        required
        fluid
      />
      <iBoolean
        v-model="form.force_game_mode"
        :error="form.errors.force_game_mode"
        :hint="Translator.tl('help_force_game_mode')"
        name="force_game_mode"
        required
        fluid
      />
      <iBoolean
        v-model="form.allow_cheats"
        :error="form.errors.allow_cheats"
        name="allow_cheats"
        required
        fluid
      />
      <iNumber
        v-model="form.max_players"
        :error="form.errors.max_players"
        name="max_players"
        :min="1"
        :max="100"
        required
        fluid
      />
      <iSelect
        v-model="form.default_player_permission_level"
        :error="form.errors.default_player_permission_level"
        name="default_player_permission_level"
        src="player_permission_levels"
        required
        fluid
      />
      <iNumber
        v-model="form.view_distance"
        :error="form.errors.view_distance"
        name="view_distance"
        :min="5"
        :max="64"
        required
        fluid
      />
      <iNumber
        v-model="form.tick_distance"
        :error="form.errors.tick_distance"
        :hint="Translator.tl('help_tick_distance')"
        name="tick_distance"
        :min="4"
        :max="12"
        required
        fluid
      />
      <iNumber
        v-model="form.player_idle_timeout"
        :error="form.errors.player_idle_timeout"
        :hint="Translator.tl('help_player_idle_timeout')"
        name="player_idle_timeout"
        :min="0"
        :max="1440"
        required
        fluid
      />
      <iBoolean
        v-model="form.texturepack_required"
        :error="form.errors.texturepack_required"
        :hint="Translator.tl('help_texturepack_required')"
        name="texturepack_required"
        required
        fluid
      />
      <iBoolean
        v-model="form.allow_list"
        :error="form.errors.allow_list"
        :hint="Translator.tl('help_allow_list')"
        name="allow_list"
        required
        fluid
      />
    </div>
  </AppForm>
</template>
