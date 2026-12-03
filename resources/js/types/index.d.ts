import { Config } from 'ziggy-js'

export interface User {
  id: string
  name?: string
  email?: string
  email_verified_at?: string
  role?: string
  phone?: string
  age?: number | null
  password?: string
  currency?: string
  language?: string
  avatar_url?: string | null
  deleted_at?: string | null
  /** The Xbox gamertag the user joins the server with */
  gamertag?: string | null
  /** The permission they play with: visitor, member or operator */
  game_permission?: string
  /** Since when they cannot join the server, while they are blocked in the game */
  game_blocked_at?: string | null
}

/** Somebody who has played in the server, as its log tells, and the user of the panel they are */
export interface Player {
  id: string
  name: string
  user_id: string | null
  user?: User | null
  first_seen_at: string | null
  last_seen_at: string | null
}

export type PageProps<
  T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
  /** The name of the app, `APP_NAME` of the .env file */
  appName: string
  /** The language of the request: the server renders the page in it, as it has no <html lang> to read */
  locale: string
  /** Whether anybody can create an account (REGISTRATION_ENABLED) */
  canRegister: boolean
  auth: {
    user: User
  }
  ziggy: Config & { location: string }
}
