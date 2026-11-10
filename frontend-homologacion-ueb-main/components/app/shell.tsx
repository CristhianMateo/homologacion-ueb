'use client'

import { ReactNode, useEffect, useRef, useState } from 'react'
import { Bell, FileText, BookOpen, ClipboardCheck, GraduationCap, LayoutDashboard, LogOut, Menu, UserRound, Users, X } from 'lucide-react'
import { api, ApiUser, UserRole } from '@/lib/api'
import { firstName, greeting, initials, todayLabel } from '@/lib/format'
import { href } from '@/lib/router'
import { ActionFeedback } from './ui'
import { CoordinatorCareerProvider, CoordinatorCareerLabel } from './coordinator-career'
import { AccessibilityPreferences } from './accessibility'

export const roleLabels: Record<UserRole, string> = {
  secretaria: 'Secretaría del Decanato',
  decano: 'Decano',
  estudiante: 'Estudiante',
  administrador: 'Administrador',
  coordinador: 'Coordinador académico',
}

type NavItem = { path: string; label: string; icon: typeof LayoutDashboard }

const navByRole: Record<UserRole, NavItem[]> = {
  decano: [{path:'',label:'Bandeja del Decanato',icon:ClipboardCheck}],
  secretaria: [
    { path: '', label: 'Inicio', icon: LayoutDashboard },
    { path: 'estudiantes', label: 'Registrar homologación', icon: GraduationCap },
    { path: 'solicitudes', label: 'Recepción y seguimiento', icon: ClipboardCheck },
    { path: 'decanato', label: 'Informes y resoluciones', icon: FileText },
  ],
  estudiante: [
    { path: '', label: 'Panel principal', icon: LayoutDashboard },
    { path: 'solicitudes', label: 'Mis solicitudes', icon: ClipboardCheck },
    { path: 'perfil', label: 'Mi perfil y antecedentes', icon: UserRound },
  ],
  coordinador: [
    { path: '', label: 'Panel principal', icon: LayoutDashboard },
    { path: 'estudiantes', label: 'Estudiantes', icon: GraduationCap },
    { path: 'mallas', label: 'Mallas curriculares', icon: BookOpen },
    { path: 'homologacion', label: 'Homologación', icon: ClipboardCheck },
    { path: 'registro-notas', label: 'Registro de Notas', icon: ClipboardCheck },
    { path: 'reconocimiento', label: 'Reconocimiento', icon: ClipboardCheck },
    {path:'decanato',label:'Informes y resoluciones',icon:FileText},
    {path:'notificaciones',label:'Notificaciones',icon:Bell},
  ],
  administrador: [
    { path: '', label: 'Inicio', icon: LayoutDashboard },
    { path: 'usuarios', label: 'Gestión de usuarios', icon: Users },
    { path: 'estudiantes', label: 'Gestión de estudiantes', icon: GraduationCap },
    { path: 'informacion-academica', label: 'Información académica', icon: BookOpen },
    { path: 'mallas', label: 'Mallas curriculares', icon: BookOpen },
  ],
}

export function AppShell({ user, role, section, onLogout, children }: { user: ApiUser; role: UserRole; section: string; onLogout: () => void; children: ReactNode }) {
  const institutional = role === 'administrador' || role === 'secretaria'
  const navActive = (path: string) => section === path
    || (role === 'coordinador' && path === 'estudiantes' && section === 'importar-estudiantes')
    || (role === 'secretaria' && path === '' && section === 'homologacion')
    || (role === 'administrador' && ((path === 'estudiantes' && ['importar-estudiantes', 'importaciones'].includes(section)) || (path === 'informacion-academica' && ['catalogos', 'plantillas', 'firma-electronica', 'requisitos'].includes(section))))
  const RoleIcon = role === 'administrador' ? Users : role === 'coordinador' ? GraduationCap : UserRound
  const headerRef = useRef<HTMLElement | null>(null)
  useEffect(() => {
    const header = headerRef.current
    if (!header) return
    const update = () => document.documentElement.style.setProperty('--app-header-height', `${header.getBoundingClientRect().height}px`)
    update()
    const observer = new ResizeObserver(update)
    observer.observe(header)
    return () => { observer.disconnect(); document.documentElement.style.removeProperty('--app-header-height') }
  }, [])
  const [menuOpen, setMenuOpen] = useState(false)
  const [unread, setUnread] = useState(0)

  useEffect(() => { setMenuOpen(false) }, [section])

  useEffect(() => {
    if (!menuOpen) return
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    const closeOnEscape = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setMenuOpen(false)
    }
    const desktop = window.matchMedia('(min-width: 901px)')
    const closeOnDesktop = () => { if (desktop.matches) setMenuOpen(false) }
    window.addEventListener('keydown', closeOnEscape)
    desktop.addEventListener('change', closeOnDesktop)
    return () => {
      document.body.style.overflow = previousOverflow
      window.removeEventListener('keydown', closeOnEscape)
      desktop.removeEventListener('change', closeOnDesktop)
    }
  }, [menuOpen])

  useEffect(() => {
    let disposed = false
    let pending = false
    const refresh = async () => {
      if (document.visibilityState === 'hidden' || pending) return
      pending = true
      try {
        const result = await api<{sin_leer:number}>('/notifications', { query: { per_page: 1, sin_leer: 1 }, fresh: true })
        if (!disposed) setUnread(result.sin_leer ?? 0)
      } catch { /* Conservar el último contador si la conexión falla. */ }
      finally { pending = false }
    }
    void refresh()
    const timer = window.setInterval(() => void refresh(), 30000)
    const update = () => void refresh()
    window.addEventListener('focus', update)
    window.addEventListener('ueb:notifications-changed', update)
    document.addEventListener('visibilitychange', update)
    return () => {
      disposed = true
      window.clearInterval(timer)
      window.removeEventListener('focus', update)
      window.removeEventListener('ueb:notifications-changed', update)
      document.removeEventListener('visibilitychange', update)
    }
  }, [role, section])

  return (
    <CoordinatorCareerProvider user={user} enabled={role === 'coordinador'}><main className={`dashboard-shell workspace-design${institutional ? ' admin-shell' : ''}${role === 'secretaria' ? ' secretary-shell' : ''}`}><ActionFeedback/>
      <aside id="workspace-menu" className={menuOpen ? 'sidebar open' : 'sidebar'} aria-label="Menú de la cuenta">
        <div className="sidebar-brand"><div className="sidebar-official-brand"><img src="/LOGO%20UEB.webp" width={860} height={177} alt="Universidad Estatal de Bolívar" /></div><button className="mobile-close" onClick={() => setMenuOpen(false)} aria-label="Cerrar menú"><X size={20} /></button></div>
        {institutional ? <p className="admin-sidebar-description">Sistema de Homologación<br />o Reconocimiento</p> : <div className="workspace-label">ESPACIO DE TRABAJO</div>}
        <nav>
          {navByRole[role].map(({ path, label, icon: Icon }) => (
            <a key={path || 'home'} aria-current={navActive(path) ? 'page' : undefined} className={navActive(path) ? 'nav-item active' : 'nav-item'} href={href(path)} onClick={() => setMenuOpen(false)}>
              <Icon size={18} /> {label}
            </a>
          ))}
        </nav>
        <div className="sidebar-bottom">
          <button className="nav-item logout" onClick={onLogout}><LogOut size={18} /> Cerrar sesión</button>
          <div className="profile"><div className="avatar">{initials(user.nombres_completos)}</div><div><strong>{user.nombres_completos}</strong><span>{roleLabels[role]}</span><CoordinatorCareerLabel compact /></div><span className="online-dot" /></div>
        </div>
      </aside>
      {menuOpen && <button className="sidebar-backdrop" onClick={() => setMenuOpen(false)} aria-label="Cerrar menú" />}
      <section className="dashboard-main">
        <header ref={headerRef} className="dashboard-header">
          <div className="header-title"><button className="menu-button" aria-expanded={menuOpen} aria-controls="workspace-menu" onClick={() => setMenuOpen(true)} aria-label="Abrir menú"><Menu size={21} /></button><div><p>{todayLabel()}</p><h1>{greeting()}, {firstName(user.nombres_completos)} <span>✦</span></h1><CoordinatorCareerLabel /></div></div>
          <div className="header-actions"><AccessibilityPreferences/>
            <span className={`role-chip role-${role}`}><RoleIcon size={14} aria-hidden="true" />{roleLabels[role]}</span>
            <a className="icon-button notification" href={href('notificaciones')} aria-label={unread ? `${unread} notificaciones sin leer` : 'Notificaciones'}><Bell size={19} />{unread > 0 && <span className="notification-count" aria-hidden="true">{unread}</span>}</a>
            <div className="header-avatar">{initials(user.nombres_completos)}</div>
            {institutional && <div className="admin-header-account"><strong>{user.nombres_completos}</strong><span>Rol: {roleLabels[role]}</span></div>}
          </div>
        </header>
        <div className="dashboard-content">{children}</div>
        <footer className="dashboard-footer"><span><span className="footer-logo">UEB</span> Sistema de Homologación Académica</span><span>Versión 1.0.0 · Ayuda y soporte</span></footer>
      </section>
    </main></CoordinatorCareerProvider>
  )
}
