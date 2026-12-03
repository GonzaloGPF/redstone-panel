<script setup lang="ts">
import ProgressBar from 'primevue/progressbar'
import AppForm from '@/Components/Core/AppForm.vue'
import iFile from '@/Components/Inputs/iFile.vue'
import useForm from '@/composables/useForm'
import { Translator } from '@/objects/Translator'

/**
 * The upload of a .mcworld, which is added to the worlds of the server without stopping it.
 */
defineProps<{
  /** The largest file the panel takes, in megabytes */
  maxSize: number
}>()
const emit = defineEmits<{ success: []; cancel: [] }>()

const { form } = useForm<{ world: File | null }>({ world: null })

const secondaryButton = {
  label: Translator.actionTitle('cancel'),
  text: true,
}

const onSubmit = () => {
  form.post(route('server-world-imports.store'), {
    preserveScroll: true,
    onSuccess: () => emit('success'),
  })
}
</script>
<template>
  <AppForm
    :loading="form.processing"
    :label="Translator.tl('import')"
    :secondary-button="secondaryButton"
    data-world-import-form
    @submit="onSubmit"
    @secondary="emit('cancel')"
  >
    <iFile
      v-model="form.world"
      :error="form.errors.world"
      :hint="Translator.tl('help_mcworld', { size: maxSize })"
      name="world"
      accept=".mcworld,.zip"
      required
    />
    <ProgressBar
      v-if="form.progress"
      :value="form.progress.percentage"
      class="h-2"
      :show-value="false"
    />
  </AppForm>
</template>
