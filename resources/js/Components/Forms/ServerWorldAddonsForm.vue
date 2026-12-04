<script setup lang="ts">
import { reactive } from 'vue'
import AppAlert from '@/Components/Core/AppAlert.vue'
import AppForm from '@/Components/Core/AppForm.vue'
import iCheck from '@/Components/Inputs/iCheck.vue'
import useForm from '@/composables/useForm'
import { Translator } from '@/objects/Translator'
import type { Addon, World } from '@/types/server'

/**
 * The addons a world plays: the ones ticked, and the ones they need. The server restarts when it is the world it
 * plays.
 */
const props = defineProps<{
  world: World
  addons: Addon[]
}>()
const emit = defineEmits<{ success: []; cancel: [] }>()

// Whether each addon is ticked, by its UUID
const ticked = reactive<Record<string, boolean>>(
  Object.fromEntries(
    props.addons.map((addon) => [
      addon.uuid,
      addon.worlds.includes(props.world.folder),
    ])
  )
)

const { form } = useForm({
  folder: props.world.folder,
  addons: [] as string[],
})

const secondaryButton = {
  label: Translator.actionTitle('cancel'),
  text: true,
}

// The names of the addons of the panel that an addon needs
const needs = (addon: Addon) =>
  props.addons
    .filter(({ uuid }) => addon.dependencies.includes(uuid))
    .map(({ name }) => name)
    .join(', ')

const onSubmit = () => {
  form.addons = props.addons
    .filter(({ uuid }) => ticked[uuid])
    .map(({ uuid }) => uuid)
  form.put(route('server-world-addons.update'), {
    preserveScroll: true,
    onSuccess: () => emit('success'),
  })
}
</script>
<template>
  <AppForm
    :loading="form.processing"
    :label="Translator.actionTitle('save')"
    :secondary-button="secondaryButton"
    data-world-addons-form
    @submit="onSubmit"
    @secondary="emit('cancel')"
  >
    <p
      class="text-sm text-muted-color"
      v-text="Translator.tl('world_addons_help')"
    />
    <div class="flex flex-col gap-1">
      <iCheck
        v-for="addon in addons"
        :key="addon.uuid"
        v-model="ticked[addon.uuid]"
        :name="`addon_${addon.uuid}`"
        :label="addon.name"
        :hint="
          [
            Translator.tl(`${addon.type}_pack`),
            needs(addon) &&
              Translator.tl('addon_needs', { addons: needs(addon) }),
          ]
            .filter(Boolean)
            .join(' · ')
        "
        binary
      />
    </div>
    <p
      v-if="form.errors.addons"
      class="text-sm text-red-600"
      v-text="form.errors.addons"
    />
    <AppAlert
      v-if="world.current"
      severity="warn"
      :message="Translator.tl('world_addons_restart')"
      data-restart-warning
    />
  </AppForm>
</template>
