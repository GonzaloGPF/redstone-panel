import Aura from '@primevue/themes/aura'
import { definePreset } from '@primevue/themes'

/**
 * Aura with the green of the grass block of Minecraft as the primary color, and zinc surfaces. The red of redstone is
 * only for the logo: as a primary color it was mistaken for the danger buttons. In the light theme the buttons are
 * one shade darker than Aura's (600 instead of 500), so their white text is readable. Every corner is square, as the
 * blocks of the game (the bevel of the buttons is in buttons.css).
 */
const Redstone = definePreset(Aura, {
  primitive: {
    borderRadius: {
      none: '0',
      xs: '0',
      sm: '0',
      md: '0',
      lg: '0',
      xl: '0',
    },
    grass: {
      50: '#f3f9ec',
      100: '#e3f1d2',
      200: '#c7e3a6',
      300: '#a3d06f',
      400: '#7fb93f',
      500: '#62a02a',
      600: '#4d8320',
      700: '#3d661c',
      800: '#33521b',
      900: '#2b451a',
      950: '#14260a',
    },
  },
  semantic: {
    primary: {
      50: '{grass.50}',
      100: '{grass.100}',
      200: '{grass.200}',
      300: '{grass.300}',
      400: '{grass.400}',
      500: '{grass.500}',
      600: '{grass.600}',
      700: '{grass.700}',
      800: '{grass.800}',
      900: '{grass.900}',
      950: '{grass.950}',
    },
    colorScheme: {
      light: {
        primary: {
          color: '{primary.600}',
          contrastColor: '#ffffff',
          hoverColor: '{primary.700}',
          activeColor: '{primary.800}',
        },
      },
    },
  },
})

export const primeVueConfig = {
  theme: {
    preset: Redstone,
    options: {
      darkModeSelector: '.app-dark',
      cssLayer: {
        name: 'primevue',
        order: 'theme, base, primevue',
      },
    },
  },
}
