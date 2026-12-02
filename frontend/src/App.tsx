import { Route, Routes } from 'react-router-dom'
import RequireAuth from './auth/RequireAuth'
import Layout from './components/Layout'
import Login from './pages/Login'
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
import AdminKnowledge from './pages/admin/AdminKnowledge'
import AdminRecords from './pages/admin/AdminRecords'
import AdminReflections from './pages/admin/AdminReflections'
import AdminAchievements from './pages/admin/AdminAchievements'
import AdminReports from './pages/admin/AdminReports'
import AdminSettings from './pages/admin/AdminSettings'
import AdminModules from './pages/admin/AdminModules'
import AdminScenarioEditor from './pages/admin/AdminScenarioEditor'
import AdminAuditLog from './pages/admin/AdminAuditLog'

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/register" element={<Register />} />
      <Route path="/privacy" element={<Privacy />} />
      <Route element={<RequireAuth />}>
        <Route element={<AdminLayout />}>
          <Route path="/admin/dashboard" element={<AdminDashboard />} />
          <Route path="/admin/users" element={<AdminUsers />} />
          <Route path="/admin/modules" element={<AdminModules />} />
          <Route path="/admin/scenarios/new" element={<AdminScenarioEditor />} />
          <Route path="/admin/scenarios/:id/edit" element={<AdminScenarioEditor />} />
          <Route path="/admin/scenarios" element={<AdminScenarios />} />
          <Route path="/admin/knowledge" element={<AdminKnowledge />} />
          <Route path="/admin/records" element={<AdminRecords />} />
          <Route path="/admin/reflections" element={<AdminReflections />} />
          <Route path="/admin/achievements" element={<AdminAchievements />} />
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


