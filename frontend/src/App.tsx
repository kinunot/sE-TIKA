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

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/register" element={<Register />} />
      <Route path="/privacy" element={<Privacy />} />
      <Route element={<RequireAuth />}>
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


