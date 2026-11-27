export type ModuleSummary = {
  slug: string
  title: string
  description: string
  total: number
  completed: number
}

export type Dashboard = {
  attempts_total: number
  scenario_total: number
  last_attempt_at: string | null
  first_try_best: number
  reflections_saved: number
  waiting_for_reflection: number
  next: { slug: string; position: number; title: string; module: string } | null
  milestone: { target: number; to_go: number }
  modules: ModuleSummary[]
  knowledge: { questions: number; last: string | null }
}