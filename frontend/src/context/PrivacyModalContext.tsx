import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'

type PrivacyModalContextValue = {
  open: (trigger?: HTMLElement) => void
  close: () => void
  isOpen: boolean
}

const PrivacyModalContext = createContext<PrivacyModalContextValue | null>(null)

export function PrivacyModalProvider({ children }: { children: ReactNode }) {
  const [isOpen, setIsOpen] = useState(false)
  const triggerRef = useRef<HTMLElement | null>(null)

  const open = useCallback((trigger?: HTMLElement) => {
    triggerRef.current = trigger ?? (
      document.activeElement instanceof HTMLElement ? document.activeElement : null
    )
    setIsOpen(true)
  }, [])

  const close = useCallback(() => setIsOpen(false), [])

  useEffect(() => {
    if (isOpen || !triggerRef.current) return
    const trigger = triggerRef.current
    triggerRef.current = null
    if (trigger.isConnected) trigger.focus()
  }, [isOpen])

  return (
    <PrivacyModalContext.Provider value={{ open, close, isOpen }}>
      {children}
    </PrivacyModalContext.Provider>
  )
}

export function usePrivacyModal() {
  const context = useContext(PrivacyModalContext)
  if (!context) throw new Error('usePrivacyModal must be used within PrivacyModalProvider')
  return context
}
