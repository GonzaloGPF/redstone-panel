<script setup lang="ts">
import ProgressBar from 'primevue/progressbar'
import AppForm from '@/Components/Core/AppForm.vue'
import iFile from '@/Components/Inputs/iFile.vue'
import useForm from '@/composables/useForm'
import { Translator } from '@/objects/Translator'

/**
 * The upload of a .mcpack or .mcaddon, whose packs are added to the addons. No world plays them until it is chosen,
 * but the worlds that played an older version of them.
 */
defineProps<{
  /** The largest file the panel takes, in megabytes */
  maxSize: number
}>()
const emit = defineEmits<{ success: []; cancel: [] }>()

const { form } = useForm<{ addon: File | null }>({ addon: null })

const secondaryButton = {
  label: Translator.actionTitle('cancel'),
  text: true,
}

const onSubmit = () => {
  form.post(route('server-addons.store'), {
    preserveScroll: true,
    onSuccess: () => emit('success'),
  })
}
</script>
<template>
  <AppForm
    :loading="form.processing"
    :label="Translator.tl('upload_addon')"
    :secondary-button="secondaryButton"
    data-addon-upload-form
    @submit="onSubmit"
    @secondary="emit('cancel')"
  >
    <iFile
      v-model="form.addon"
      :error="form.errors.addon"
      :hint="Translator.tl('help_mcaddon', { size: maxSize })"
      name="addon"
      accept=".mcpack,.mcaddon,.zip"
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
