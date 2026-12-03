<script setup lang="ts">
import AppForm from '@/Components/Core/AppForm.vue'
import iText from '@/Components/Inputs/iText.vue'
import useForm from '@/composables/useForm'
import { Translator } from '@/objects/Translator'
import { useConfirm } from '@/stores/confirm'

/**
 * A new world: the server restarts to generate it, after warning its players, and plays it, so it is confirmed first.
 */
const emit = defineEmits<{ success: []; cancel: [] }>()

const { showConfirm } = useConfirm()

const { form } = useForm({ name: '', seed: '' })

const secondaryButton = {
  label: Translator.actionTitle('cancel'),
  text: true,
}

const onSubmit = async () => {
  const confirmed = await showConfirm(
    Translator.tl('create_world_confirm', { world: form.name.trim() }),
    { okText: Translator.tl('create_and_restart') }
  )

  if (!confirmed) return

  form.post(route('server-worlds.store'), {
    preserveScroll: true,
    onSuccess: () => emit('success'),
  })
}
</script>
<template>
  <AppForm
    :loading="form.processing"
    :label="Translator.tl('create_world')"
    :secondary-button="secondaryButton"
    data-world-create-form
    @submit="onSubmit"
    @secondary="emit('cancel')"
  >
    <iText
      v-model="form.name"
      :error="form.errors.name"
      :hint="Translator.tl('help_world_name')"
      name="name"
      required
      fluid
    />
    <iText
      v-model="form.seed"
      :error="form.errors.seed"
      :hint="Translator.tl('help_seed')"
      name="seed"
      fluid
    />
  </AppForm>
</template>
