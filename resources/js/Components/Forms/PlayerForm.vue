<script setup lang="ts">
import AppForm from '@/Components/Core/AppForm.vue'
import iAutoComplete from '@/Components/Inputs/iAutoComplete.vue'
import useForm from '@/composables/useForm'
import { Translator } from '@/objects/Translator'
import { ref } from 'vue'
import { Player } from '@/types'
import type { InputValue, OptionItem } from '@/types/input'

/**
 * The user of the panel a player of the log is: their gamertag becomes the one of the player, so they can join with
 * it. Without a user, the player is unlinked.
 */
const props = defineProps<{ player: Player }>()
const emit = defineEmits<{ success: []; cancel: [] }>()

// The autocomplete holds the user chosen (an object with its id and name), or nothing
const selected = ref<InputValue>(
  props.player.user
    ? { id: props.player.user.id, name: props.player.user.name }
    : undefined
)

const { form } = useForm({ user_id: null as string | null })

const secondaryButton = {
  label: Translator.actionTitle('cancel'),
  text: true,
}

const onSubmit = () => {
  const user = selected.value as OptionItem | undefined

  form.user_id = typeof user === 'object' && user?.id ? user.id : null
  form.put(route('players.update', props.player.id), {
    preserveState: true,
    preserveScroll: true,
    onSuccess: () => emit('success'),
  })
}
</script>
<template>
  <AppForm
    :label="Translator.actionTitle('save')"
    :loading="form.processing"
    :secondary-button="secondaryButton"
    data-player-form
    @submit="onSubmit"
    @secondary="emit('cancel')"
  >
    <p
      class="text-sm text-muted-color"
      v-text="Translator.tl('link_player_help', { player: player.name })"
    />
    <iAutoComplete
      v-model="selected"
      :error="form.errors.user_id"
      name="user_id"
      model="user"
      src="user"
      :placeholder="Translator.tl('search_user')"
      dropdown
      clearable
      fluid
    />
  </AppForm>
</template>
