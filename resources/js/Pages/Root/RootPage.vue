<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppButton from '@/Components/Core/AppButton.vue'
import AppLogoMark from '@/Components/Core/AppLogoMark.vue'
import { Translator } from '@/objects/Translator'

/** Whether the server is online is deferred: undefined until the backend tells it, so the mark blinks meanwhile */
type Props = {
  online?: boolean
}

const props = defineProps<Props>()
const page = usePage()

const state = computed(() => {
  if (props.online === undefined) return 'loading'

  return props.online ? 'online' : 'offline'
})
</script>
<template>
  <div
    class="mx-auto flex min-h-[70vh] w-full max-w-2xl flex-col items-center justify-center gap-6 py-12 text-center"
  >
    <Head :title="Translator.tl('home')" />
    <AppLogoMark
      :state="state"
      :title="page.props.appName"
      class="size-28 md:size-32"
    />
    <div class="flex flex-col gap-2">
      <h1 class="text-4xl font-bold md:text-5xl" v-text="page.props.appName" />
      <p
        class="text-muted-color text-lg"
        data-tagline
        v-text="Translator.tl('tagline')"
      />
    </div>
    <AppButton
      :label="Translator.tl('see_server')"
      icon="arrow_forward"
      icon-position="right"
      size="large"
      :href="route('server.show')"
      data-see-server
    />
  </div>
</template>
