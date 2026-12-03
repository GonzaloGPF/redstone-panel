<script setup lang="ts">
import { useTemplateRef } from 'vue'
import AppButton from '@/Components/Core/AppButton.vue'
import InputLayout from '@/Layouts/InputLayout.vue'
import { Formatter } from '@/objects/Formatter'
import { Translator } from '@/objects/Translator'
import type { InputProps } from '@/types/input'

type Props = Omit<InputProps, 'modelValue'> & {
  /** The extensions or types the browser offers to choose, as .mcworld */
  accept?: string
}

const props = defineProps<Props>()

/** The file chosen by the user */
const file = defineModel<File | null>({ default: null })

const inputElement = useTemplateRef<HTMLInputElement>('inputElement')

const onChange = (event: Event) => {
  const input = event.target as HTMLInputElement

  file.value = input.files?.[0] ?? null
  // The same file can be chosen again after changing it
  input.value = ''
}
</script>
<template>
  <InputLayout v-bind="props" :hide-details="hideDetails">
    <div class="flex min-w-0 items-center gap-3">
      <AppButton
        :label="Translator.tl('choose_file')"
        :disabled="disabled"
        icon="upload_file"
        size="small"
        severity="secondary"
        outlined
        @click="inputElement?.click()"
      />
      <span
        class="truncate text-sm"
        :class="{ 'text-muted-color': !file }"
        data-file-name
        v-text="
          file
            ? `${file.name} (${Formatter.bytes(file.size)})`
            : Translator.tl('no_file_chosen')
        "
      />
      <input
        :id="id"
        ref="inputElement"
        :name="name"
        :accept="accept"
        :disabled="disabled"
        type="file"
        class="hidden"
        @change="onChange"
      />
    </div>
  </InputLayout>
</template>
