import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { AuthProvider } from './auth/AuthContext'
import App from './App'
import PrivacyModal from './components/PrivacyModal'
import { PrivacyModalProvider } from './context/PrivacyModalContext'
import { LanguageProvider } from './i18n/LanguageContext'
import '@fontsource-variable/inter'
import '@fontsource-variable/source-serif-4'
import './index.css'

const queryClient = new QueryClient()

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <LanguageProvider>
        <PrivacyModalProvider>
          <BrowserRouter>
            <AuthProvider>
              <App />
            </AuthProvider>
          </BrowserRouter>
          <PrivacyModal />
        </PrivacyModalProvider>
      </LanguageProvider>
    </QueryClientProvider>
  </StrictMode>,
)
