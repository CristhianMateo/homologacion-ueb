'use client'

import { useEffect, useRef, useState } from 'react'
import { Settings2, Sun, Moon, Monitor } from 'lucide-react'

type Preferences = { largeText: boolean; contrast: boolean; reducedMotion: boolean; theme: 'light' | 'dark' | 'system' }
const defaults: Preferences = { largeText: false, contrast: false, reducedMotion: false, theme: 'light' }

export function AccessibilityPreferences() {
  const [preferences, setPreferences] = useState(defaults)
  const detailsRef = useRef<HTMLDetailsElement>(null)
  const [ready, setReady] = useState(false)
  useEffect(() => {
    try {
      const saved = JSON.parse(localStorage.getItem('ueb-workspace-preferences') ?? '{}')
      setPreferences({largeText: saved.largeText === true, contrast: saved.contrast === true, reducedMotion: saved.reducedMotion === true, theme: ['light','dark','system'].includes(saved.theme) ? saved.theme : 'light'})
    } catch { /* Usar valores predeterminados si el almacenamiento no está disponible. */ }
    setReady(true)
  }, [])
  useEffect(() => {
    if (!ready) return
    const root = document.documentElement
    root.classList.toggle('a11y-large-text', preferences.largeText)
    root.classList.toggle('a11y-contrast', preferences.contrast)
    root.classList.toggle('a11y-reduced-motion', preferences.reducedMotion)
    try { localStorage.setItem('ueb-workspace-preferences', JSON.stringify(preferences)) } catch { /* Preferencias válidas en esta sesión. */ }
  }, [preferences, ready])
  useEffect(() => {
    if (!ready) return
    const media = window.matchMedia('(prefers-color-scheme: dark)')
    const apply = () => {
      document.documentElement.dataset.theme = preferences.theme === 'system' ? (media.matches ? 'dark' : 'light') : preferences.theme
      document.documentElement.style.colorScheme = document.documentElement.dataset.theme
    }
    apply(); media.addEventListener('change', apply)
    return () => media.removeEventListener('change', apply)
  }, [preferences.theme, ready])
  useEffect(() => () => {
    const root = document.documentElement
    delete root.dataset.theme
    root.style.removeProperty('color-scheme')
    root.classList.remove('a11y-large-text', 'a11y-contrast', 'a11y-reduced-motion')
  }, [])
  useEffect(() => {
    const close = (event: PointerEvent) => { if (detailsRef.current?.open && !detailsRef.current.contains(event.target as Node)) detailsRef.current.open = false }
    document.addEventListener('pointerdown', close)
    return () => document.removeEventListener('pointerdown', close)
  }, [])
  return <details ref={detailsRef} className="accessibility-preferences" onKeyDown={event => {
    if (event.key === 'Escape') { event.currentTarget.open = false; event.currentTarget.querySelector('summary')?.focus() }
  }}>
    <summary aria-label="Configuración de apariencia y accesibilidad" title="Apariencia y accesibilidad"><Settings2 size={20} aria-hidden="true"/></summary>
    <div className="accessibility-options">
      <strong>Apariencia y accesibilidad</strong>
      <fieldset className="theme-options"><legend>Tema de la página</legend><div>{([['light','Claro',Sun],['dark','Oscuro',Moon],['system','Sistema',Monitor]] as const).map(([value,label,Icon])=><button key={value} type="button" aria-pressed={preferences.theme===value} onClick={()=>setPreferences({...preferences,theme:value})}><Icon size={18} aria-hidden="true"/>{label}</button>)}</div></fieldset>
      <p>Se guardan en este navegador. También puedes usar el zoom del navegador.</p>
      {([['largeText','Texto ampliado'],['contrast','Mayor contraste'],['reducedMotion','Reducir animaciones']] as const).map(([key,label]) => <label key={key}><input type="checkbox" checked={preferences[key]} onChange={event => setPreferences({...preferences,[key]:event.target.checked})}/>{label}</label>)}
      <button type="button" className="btn btn-outline" onClick={() => setPreferences(defaults)}>Restablecer preferencias</button>
    </div>
  </details>
}
