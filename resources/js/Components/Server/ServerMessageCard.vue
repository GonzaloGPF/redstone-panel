<script setup lang="ts">
import AppButton from '@/Components/Core/AppButton.vue'
import AppCard from '@/Components/Core/AppCard.vue'
import iText from '@/Components/Inputs/iText.vue'
import useForm from '@/composables/useForm.js'
import { Translator } from '@/objects/Translator'

type Props = {
  /** Nobody reads the chat of a server that is offline */
  disabled?: boolean
}

defineProps<Props>()

const { form } = useForm({ message: '' })

function send() {
  form.post(route('server-messages.store'), {
    preserveScroll: true,
    onSuccess: () => form.reset(),
  })
}
</script>
<template>
  <AppCard
    :title="Translator.tl('message_to_players')"
    icon="campaign"
    data-server-message
  >
    <form class="flex flex-col gap-3" @submit.prevent="send">
      <p
        class="text-sm text-muted-color"
        v-text="Translator.tl('message_to_players_help')"
      />
      <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
        <iText
          v-model="form.message"
          :error="form.errors.message"
          :disabled="disabled"
          name="message"
          prepend-icon="chat"
          class="grow"
          maxlength="200"
          fluid
        />
        <AppButton
          type="submit"
          :label="Translator.actionTitle('send')"
          icon="send"
          :loading="form.processing"
          :disabled="disabled || !(form.message ?? '').trim()"
          data-send-message
        />
      </div>
    </form>
  </AppCard>
</template>
