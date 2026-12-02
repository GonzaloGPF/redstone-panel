export type DashboardStats = {
  users: number
  /** The hours of the sessions that started this month, the one on the way until now */
  hoursThisMonth: number
  sessionsThisMonth: number
  /** In bytes: null when the server is not installed in this machine */
  worldSize: number | null
}

/** The users created in a month, given as Y-m */
export type MonthlyTotal = {
  month: string
  total: number
}
