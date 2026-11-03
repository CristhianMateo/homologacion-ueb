'use client'

import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import { type ApiUser } from '@/lib/api'

type Career = { id: number; nombre: string }
type Scope = { careers: Career[]; careerId: string; setCareerId: (id: string) => void }
const CoordinatorCareerContext = createContext<Scope | null>(null)

export function CoordinatorCareerProvider({ user, enabled, children }: { user: ApiUser; enabled: boolean; children: ReactNode }) {
  const careers = user.carreras_coordinadas ?? []
  const ids = careers.map(c => c.id).join(',')
  const [selected, setSelected] = useState('')
  const careerId = careers.length === 1 ? String(careers[0].id) : careers.some(c => String(c.id) === selected) ? selected : ''
  useEffect(() => {
    if (!enabled) return
    try {
      const saved = sessionStorage.getItem(`ueb:coordinator-career:${user.id}`) ?? ''
      setSelected(careers.some(c => String(c.id) === saved) ? saved : '')
    } catch { setSelected('') }
  }, [enabled, user.id, ids])
  function setCareerId(id: string) {
    if (id && !careers.some(c => String(c.id) === id)) return
    setSelected(id)
    try { sessionStorage.setItem(`ueb:coordinator-career:${user.id}`, id) } catch { /* La selección sigue disponible en memoria. */ }
  }
  return <CoordinatorCareerContext.Provider value={enabled ? { careers, careerId, setCareerId } : null}>{children}</CoordinatorCareerContext.Provider>
}

export function useCoordinatorCareer() { return useContext(CoordinatorCareerContext) }

export function CoordinatorCareerLabel({ compact = false }: { compact?: boolean }) {
  const scope = useCoordinatorCareer()
  if (!scope) return null
  const selected = scope.careers.find(c => String(c.id) === scope.careerId)
  if (compact) return <span className="coordinator-profile-career">{selected?.nombre ?? (scope.careers.length ? `${scope.careers.length} carreras asignadas` : 'Sin carrera asignada')}</span>
  return <div className="coordinator-career-context">
    {scope.careers.length > 1 ? <label>Carrera de trabajo<select aria-label="Carrera de trabajo del Coordinador" value={scope.careerId} onChange={event => scope.setCareerId(event.target.value)}><option value="">Todas mis carreras</option>{scope.careers.map(c => <option key={c.id} value={c.id}>{c.nombre}</option>)}</select><small>Filtra el padrón y los trámites. Cada expediente conserva su carrera.</small></label> : <div><span>Carrera asignada</span><strong>{selected?.nombre ?? 'Sin carrera asignada. Solicita su asignación al Administrador.'}</strong></div>}
  </div>
}
