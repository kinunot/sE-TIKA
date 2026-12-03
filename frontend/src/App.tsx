import { Navigate, Route, Routes } from 'react-router-dom'
import RequireAuth from './auth/RequireAuth'
import Layout from './components/Layout'
import Login from './pages/Login'
import ForgotPassword from './pages/ForgotPassword'
import ResetPassword from './pages/ResetPassword'
import ChangePassword from './pages/ChangePassword'
import Register from './pages/Register'
import Home from './pages/Home'
import ScenarioPlayer from './pages/ScenarioPlayer'
import Training from './pages/Training'
import Knowledge from './pages/Knowledge'
import Records from './pages/Records'
import Achievements from './pages/Achievements'
import Certificate from './pages/Certificate'
import About from './pages/About'
import Feedback from './pages/Feedback'
import Privacy from './pages/Privacy'
import Settings from './pages/Settings'
import AdminLayout from './components/AdminLayout'
import AdminDashboard from './pages/admin/AdminDashboard'
import AdminUsers from './pages/admin/AdminUsers'
import AdminScenarios from './pages/admin/AdminScenarios'
import AdminModuleScenarios from './pages/admin/AdminModuleScenarios'
import AdminKnowledge from './pages/admin/AdminKnowledge'
import AdminReflections from './pages/admin/AdminReflections'
import AdminReports from './pages/admin/AdminReports'
import AdminSettings from './pages/admin/AdminSettings'
import AdminScenarioEditor from './pages/admin/AdminScenarioEditor'
import AdminAuditLog from './pages/admin/AdminAuditLog'
import AdminFeedback from './pages/admin/AdminFeedback'
import AdminUserDetail from './pages/admin/AdminUserDetail'
import AdminTraineePerformance from './pages/admin/AdminTraineePerformance'
import AdminRecords from './pages/admin/AdminRecords'
import AdminAchievements from './pages/admin/AdminAchievements'

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/forgot-password" element={<ForgotPassword />} />
      <Route path="/reset-password" element={<ResetPassword />} />
      <Route path="/register" element={<Register />} />
      <Route path="/privacy" element={<Privacy />} />
      <Route element={<RequireAuth />}>
        <Route path="/change-password" element={<ChangePassword />} />
        <Route element={<AdminLayout />}>
          <Route path="/admin/dashboard" element={<AdminDashboard />} />
          <Route path="/admin/users" element={<AdminUsers />} />
          <Route path="/admin/users/:id" element={<AdminUserDetail />} />
          <Route path="/admin/users/:id/performance" element={<AdminTraineePerformance />} />
          <Route path="/admin/feedback" element={<AdminFeedback />} />
          <Route path="/admin/feedback/:id" element={<AdminFeedback />} />
          <Route path="/admin/records" element={<AdminRecords />} />
          <Route path="/admin/achievements" element={<AdminAchievements />} />
          <Route path="/admin/modules" element={<Navigate to="/admin/scenarios" replace />} />
          <Route path="/admin/scenarios/modules/:moduleId" element={<AdminModuleScenarios />} />
          <Route path="/admin/scenarios/new" element={<AdminScenarioEditor />} />
          <Route path="/admin/scenarios/:id/edit" element={<AdminScenarioEditor />} />
          <Route path="/admin/scenarios" element={<AdminScenarios />} />
          <Route path="/admin/knowledge" element={<AdminKnowledge />} />
          <Route path="/admin/reflections" element={<AdminReflections />} />
          <Route path="/admin/reports" element={<AdminReports />} />
          <Route path="/admin/settings" element={<AdminSettings />} />
          <Route path="/admin/audit-logs" element={<AdminAuditLog />} />
        </Route>
        <Route element={<Layout />}>
          <Route path="/" element={<Home />} />
          <Route path="/training" element={<Training />} />
          <Route path="/training/:slug" element={<ScenarioPlayer />} />
          <Route path="/knowledge" element={<Knowledge />} />
          <Route path="/records" element={<Records />} />
          <Route path="/achievements" element={<Achievements />} />
          <Route path="/certificates/:module" element={<Certificate />} />
          <Route path="/about" element={<About />} />
          <Route path="/settings" element={<Settings />} />
          <Route path="/feedback" element={<Feedback />} />
        </Route>
      </Route>
    </Routes>
  )
}


