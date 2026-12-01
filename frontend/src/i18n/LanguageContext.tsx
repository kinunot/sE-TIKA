import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import en, { type TranslationKey } from './en'
import tl from './tl'

export type Language = 'en' | 'tl'

type LanguageContextValue = {
  language: Language
  setLanguage: (language: Language) => void
  t: (key: TranslationKey, params?: Record<string, string | number>) => string
  locale: string
}

const LanguageContext = createContext<LanguageContextValue | null>(null)

function getInitialLanguage(): Language {
  const saved = window.localStorage.getItem('etika.lang')
  return saved === 'tl' ? 'tl' : 'en'
}

export function LanguageProvider({ children }: { children: ReactNode }) {
  const [language, setLanguageState] = useState<Language>(getInitialLanguage)

  const setLanguage = useCallback((next: Language) => {
    setLanguageState(next)
    window.localStorage.setItem('etika.lang', next)
  }, [])

  useEffect(() => {
    document.documentElement.lang = language === 'tl' ? 'fil' : 'en'
  }, [language])

  const t = useCallback((key: TranslationKey, params?: Record<string, string | number>) => {
    const dictionary = language === 'tl' ? tl : en
    let value = dictionary[key] ?? en[key] ?? String(key)
    if (params) {
      for (const [name, param] of Object.entries(params)) {
        value = value.replaceAll(`{${name}}`, String(param))
      }
    }
    return value
  }, [language])

  const value = useMemo(() => ({
    language,
    setLanguage,
    t,
    locale: language === 'tl' ? 'fil-PH' : 'en-US',
  }), [language, setLanguage, t])

  return <LanguageContext.Provider value={value}>{children}</LanguageContext.Provider>
}

export function useT() {
  const context = useContext(LanguageContext)
  if (!context) throw new Error('useT must be used inside LanguageProvider')
  return context
}
