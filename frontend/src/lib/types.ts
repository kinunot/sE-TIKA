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
  milestone: { target: number; to_go: number } | null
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
  scenario_title: string
  option_label: string
  is_best_practice: boolean
  outcome: string | null
  principle: string | null
  recommended: { id: number | null; label: string | null; summary: string | null }
  next: { slug: string; title: string } | null
  module_completion: {
    module: { slug: string; title: string }
    completed: number
    total: number
    module_just_completed: boolean
    best_practice_answers: number
    answers: number
    certificate_earned: boolean
    next_module: {
      slug: string
      title: string
      first_scenario: { slug: string; title: string }
    } | null
  }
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

export type AchievementData = {
  stats: {
    certificates_earned: number
    certificates_total: number
    scenarios_completed: number
    scenarios_total: number
    best_knowledge_percent: number | null
  }
  certificates: {
    slug: string
    title: string
    completed: number
    total: number
    earned: boolean
    earned_at: string | null
  }[]
  milestones: {
    key: string
    title: string
    description: string
    earned: boolean
  }[]
}

export type KnowledgeQuestionItem = {
  id: number
  question: string
  options: { id: number; label: string }[]
}

export type KnowledgeData = {
  questions: number
  results: {
    id: number
    score: number
    total: number
    completed_at: string
  }[]
}

export type KnowledgeStart = {
  result_id: number
  questions: KnowledgeQuestionItem[]
}

export type KnowledgeAnswer = {
  correct: boolean
  correct_option_id: number
  explanation: string
}

export type KnowledgeFinish = {
  score: number
  total: number
  percent: number
}

export type RecordData = {
  stats: {
    completed: number
    first_try_best: number
    reflections: number
    knowledge_average: number | null
  }
  attempts: {
    id: number
    slug: string
    module: string
    title: string
    recommended_summary: string
    option_label: string | null
    outcome: string | null
    principle: string | null
    first_try_best: boolean
    date: string
    reflection: { id: number; body: string } | null
  }[]
  knowledge: {
    id: number
    score: number
    total: number
    completed_at: string
  }[]
}

export type CertificateData = {
  module: string
  name: string
  date: string
}

export type NotificationType =
  | 'milestone_reached'
  | 'certificate_earned'
  | 'knowledge_high_score'
  | 'privacy_notice_updated'

export type UserNotification = {
  id: number
  type: NotificationType
  title: string
  body: string | null
  link: string
  read_at: string | null
  created_at: string
}

export type NotificationsResponse = {
  data: UserNotification[]
  unread_count: number
}
