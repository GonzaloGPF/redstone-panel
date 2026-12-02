import { createSSRApp, h, type DefineComponent } from 'vue'
import { renderToString } from '@vue/server-renderer'
import { createInertiaApp } from '@inertiajs/vue3'
import createServer from '@inertiajs/vue3/server'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import { app } from '@/config/app'
import BaseLayout from '@/Layouts/BaseLayout.vue'
import { registerDirectives } from '@/directives/primevue'
import { registerPlugins } from '@/plugins/registerPlugins'
import { route as ziggyRoute } from '../../vendor/tightenco/ziggy/dist'

/**
 * The routes of the page, as Laravel shares them (the ziggy prop), for route() in the server: the browser has them
 * from @routes, the server only from the page.
 */
function ziggyConfigOf(props: Record<string, unknown>) {
  const ziggy = props.ziggy as { location: string } & Record<string, unknown>

  return { ...ziggy, location: new URL(ziggy.location) }
}

createServer((page) =>
  createInertiaApp({
    page,
    render: renderToString,
    title: (title) => app.getAppTitle(title, page.props.appName as string),
    resolve: (name) => {
      const page = resolvePageComponent(
        `./Pages/${name}.vue`,
        import.meta.glob<DefineComponent>('./Pages/**/*.vue')
      )

      page.then((module) => {
        module.default.layout = module.default.layout || BaseLayout
      })

      return page
    },
    setup({ App, props, plugin }) {
      const app = createSSRApp({ render: () => h(App, props) }).use(plugin)
      const ziggy = ziggyConfigOf(page.props)

      // The components call route() as a global, as the browser has it: the server needs it too, with the routes
      // of this page. Only the current location changes from a page to another, which route() alone does not use.
      globalThis.route = ((
        name?: string,
        params?: unknown,
        absolute?: boolean
      ) => ziggyRoute(name, params, absolute, ziggy)) as typeof route

      registerPlugins(app, page.props, true)
      registerDirectives(app)

      return app
    },
  })
)
