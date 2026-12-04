export type LogSource = 'server' | 'panel'

export type LogLevel = 'debug' | 'info' | 'warning' | 'error'

/** An entry of a log: a line, with the ones without a prefix that follow it (a trace, a banner) as its details */
export type LogEntry = {
  /** As the log writes it, if the line says it */
  at: string | null
  level: LogLevel
  message: string
  details: string | null
}

/** The last entries of a log, the newest first */
export type LogPage = {
  /** Its file, or null when there is none yet */
  file: string | null
  entries: LogEntry[]
  /** The most entries given */
  limit: number
  /** When it was cleared: what it had until then is no longer given */
  clearedAt: string | null
}
