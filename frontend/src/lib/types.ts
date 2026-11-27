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

export type ScenarioDetail = {
  id: number
  slug: string
  number: number
  title: string
  level: string
  situation: string
  module: { slug: string; title: string }
  options: { id: number; label: string }[]
  attempted: boolean
}

export type AnswerResult = {
  attempt_id: number
  is_best_practice: boolean
  outcome: string | null
  principle: string | null
  recommended: { id: number | null; label: string | null; summary: string | null }
  next: { slug: string; title: string } | null
}

export type ModuleInfo = {
  slug: string
  title: string
  description: string
  total: number
  completed: number
}

export type ScenarioListItem = {
  slug: string
  number: number
  title: string
  summary: string
  level: string
  attempted: boolean
}
