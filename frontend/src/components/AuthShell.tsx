import type { ReactNode } from 'react'
import Icon from './Icon'
import PrivacyNoticeLink from './PrivacyNoticeLink'
import { useT } from '../i18n/LanguageContext'

export default function AuthShell({ children }: { children: ReactNode }) {
  const { t } = useT()
  return (
    <div className="auth-page">
      <header className="auth-top">
        <span className="logo-mark"><Icon name="shield" size={22} /></span>
        <div>
          <div className="logo-text">E-TIKA POLICE</div>
          <div className="tagline">ETHICS &middot; INTEGRITY &middot; KNOWLEDGE &middot; ACCOUNTABILITY</div>
        </div>
      </header>
      <main className="auth-main">{children}</main>
      <p className="auth-foot">
        {t('auth_footer')} <PrivacyNoticeLink>{t('settings_privacy_notice')}</PrivacyNoticeLink>
      </p>
    </div>
  )
}
