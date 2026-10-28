'use client'

import { Children, isValidElement, InputHTMLAttributes, ReactNode, useCallback, useEffect, useRef, useState, type FormEvent, type KeyboardEvent, type MouseEvent } from 'react'
import { ArrowLeft, ChevronLeft, ChevronRight, CircleAlert, CircleCheck, CircleX, Clock3, SearchCheck, Inbox, LoaderCircle, MoreHorizontal, RotateCcw, FileText, type LucideIcon } from 'lucide-react'
import { ApiError, invalidateApiCache } from '@/lib/api'
import { estadoClass, estadoLabel } from '@/lib/format'
import { href } from '@/lib/router'

// ---------------------------------------------------------------------------
// Carga de datos
// ---------------------------------------------------------------------------

export function useAsync<T>(loader: () => Promise<T>, deps: unknown[]) {
  const [data, setData] = useState<T | null>(null)
  const [error, setError] = useState<ApiError | Error | null>(null)
  const [pending, setPending] = useState(true)
  const loaderRef = useRef(loader)
  const sequence = useRef(0)
  const mounted = useRef(false)
  loaderRef.current = loader
  const load = useCallback(async () => {
    const request = ++sequence.current
    setPending(true)
    setError(null)
    try {
      const result = await loaderRef.current()
      if (mounted.current && request === sequence.current) setData(result)
    } catch (err) {
      if (mounted.current && request === sequence.current) setError(err as Error)
    } finally {
      if (mounted.current && request === sequence.current) setPending(false)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps)
  const reload = useCallback(async () => { window.dispatchEvent(new Event('ueb:reload')); invalidateApiCache(); await load() }, [load])
  useEffect(() => {
    mounted.current = true
    void load()
    return () => { mounted.current = false; sequence.current++ }
  }, [load])
  // Mantener el contenido visible durante actualizaciones en segundo plano.
  return { data, error, loading: pending && data === null, refreshing: pending && data !== null, reload, setData }
}

export function useDebouncedValue<T>(value: T, delay = 250) {
  const [debounced, setDebounced] = useState(value)
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delay)
    return () => clearTimeout(timer)
  }, [value, delay])
  return debounced
}

/** Ejecuta una acción de escritura mostrando su error y ocupado. */
export function useAction({ persistErrors = false }: { persistErrors?: boolean } = {}) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<ApiError | Error | null>(null)
  const [message, setMessage] = useState('')

  useEffect(() => {
    if (!message) return
    window.dispatchEvent(new CustomEvent('ueb:success', { detail: message }))
    const timer = setTimeout(() => setMessage(''), 5000)
    return () => clearTimeout(timer)
  }, [message])

  useEffect(() => {
    if (!error || persistErrors) return
    const timer = setTimeout(() => setError(null), 12000)
    return () => clearTimeout(timer)
  }, [error, persistErrors])

  useEffect(() => {
    const clear = () => { setError(null); setMessage('') }
    const clearError = () => setError(null)
    window.addEventListener('hashchange', clear)
    window.addEventListener('ueb:reload', clearError)
    return () => {
      window.removeEventListener('hashchange', clear)
      window.removeEventListener('ueb:reload', clearError)
    }
  }, [])

  async function run<T>(action: () => Promise<T>, success?: string): Promise<T | undefined> {
    setBusy(true)
    setError(null)
    setMessage('')
    try {
      const result = await action()
      if (success) setMessage(success)
      return result
    } catch (err) {
      setError(err as Error)
      return undefined
    } finally {
      setBusy(false)
    }
  }

  return { busy, error, message, run, setError, setMessage }
}

export function fieldError(error: unknown, field: string): string | undefined {
  if (error instanceof ApiError) return error.errors[field]?.[0]
  return undefined
}

// ---------------------------------------------------------------------------
// Presentación
// ---------------------------------------------------------------------------

export function PageHeader({ kicker, title, subtitle, back, actions, icon: Icon }: { kicker?: string; title: string; subtitle?: string; back?: string; actions?: ReactNode; icon?: LucideIcon }) {
  return (
    <div className="page-head">
      <div>
        {back && <a className="back-link" href={href(back)}><ArrowLeft size={14} /> Volver</a>}
        <nav className="page-breadcrumb" aria-label="Ubicación actual"><span>{kicker || 'Espacio de trabajo'}</span><span aria-hidden="true">/</span><span aria-current="page">{title}</span></nav>
        {kicker && <p className="section-kicker">{kicker}</p>}
        <h2 className="page-title">{Icon && <span className="page-title-icon"><Icon size={21} aria-hidden="true" /></span>}{title}</h2>
        {subtitle && <p className="page-subtitle">{subtitle}</p>}
      </div>
      {actions && <div className="page-actions">{actions}</div>}
    </div>
  )
}

export function Panel({ title, actions, children, className = '', icon: Icon }: { title?: string; actions?: ReactNode; children: ReactNode; className?: string; icon?: LucideIcon }) {
  const TitleIcon = Icon ?? FileText
  return (
    <section className={`panel ${className}`}>
      {(title || actions) && <header className="panel-head">{title && <div className="panel-title-group"><span className="panel-title-icon"><TitleIcon size={19} aria-hidden="true" /></span><h3>{title}</h3></div>}{actions && <div className="panel-actions">{actions}</div>}</header>}
      <div className="panel-body">{children}</div>
    </section>
  )
}

export function Alert({ error, message, onRetry, inlineFields = false }: { error?: Error | null; message?: string; onRetry?: () => void; inlineFields?: boolean }) {
  if (error) {
    const fields = error instanceof ApiError ? [...new Set(Object.values(error.errors).flat())] : []
    if (inlineFields && fields.length) return null
    return (
      <div className="api-alert" role="alert">
        <CircleAlert className="feedback-icon" size={19} aria-hidden="true" />
        <div><strong>{fields.length ? 'Revisa los siguientes datos para continuar:' : error.message}</strong>{fields.length > 0 && <ul>{fields.map(text => <li key={text}>{text}</li>)}</ul>}</div>
        {onRetry && <button onClick={onRetry}><RotateCcw size={14} aria-hidden="true" />Reintentar</button>}
      </div>
    )
  }
  if (message) return <div className="api-success" role="status"><CircleCheck className="feedback-icon" size={19} aria-hidden="true" /><span>{message}</span></div>
  return null
}

export function Loading({ text = 'Cargando...' }: { text?: string }) {
  return <div className="empty-row visual-empty" role="status"><div className="loading-skeleton" aria-hidden="true"><span /><span /><span /></div><LoaderCircle className="loading-icon" size={24} aria-hidden="true" /><span>{text}</span></div>
}

export function Empty({ children }: { children: ReactNode }) {
  return <div className="empty-row visual-empty"><span className="empty-icon"><Inbox size={24} aria-hidden="true" /></span><div>{children}</div></div>
}

/** A row is navigable only when its caller supplies an existing, unambiguous action. */
export function NavigableRow({ children, onOpen, label, className = '' }: { children: ReactNode; onOpen: () => void; label: string; className?: string }) {
  function interactive(target: EventTarget | null) {
    return target instanceof Element && !!target.closest('a, button, input, select, textarea, summary, [contenteditable="true"]')
  }
  function click(event: MouseEvent<HTMLTableRowElement>) {
    if (!event.defaultPrevented && !interactive(event.target) && !window.getSelection()?.toString()) onOpen()
  }
  function keyDown(event: KeyboardEvent<HTMLTableRowElement>) {
    if (event.target === event.currentTarget && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); onOpen() }
  }
  return <tr className={`clickable navigable-row ${className}`} tabIndex={0} aria-label={label} onClick={click} onKeyDown={keyDown}>{children}</tr>
}

export function RowActions({ children, label = 'Más acciones' }: { children: ReactNode; label?: string }) {
  return <details className="table-action-menu"><summary aria-label={label} title={label}><MoreHorizontal size={20} aria-hidden="true" /></summary><div className="table-action-menu-items" onClick={event => { if ((event.target as Element).closest('button:not(:disabled), a')) event.currentTarget.closest('details')?.removeAttribute('open') }}>{children}</div></details>
}

export function StatusPill({ estado, label }: { estado?: string | null; label?: string }) {
  const tone = estadoClass(estado)
  const Icon = tone === 'approved' ? CircleCheck : tone === 'rejected' ? CircleX : estado === 'observado' ? CircleAlert : estado === 'en_revision' || estado === 'en_proceso' ? SearchCheck : Clock3
  return <span className={`status ${tone}`}><Icon size={15} aria-hidden="true" />{label ?? estadoLabel(estado)}</span>
}

export function Pager({ meta, onPage }: { meta?: { current_page: number; last_page: number; total: number }; onPage: (page: number) => void }) {
  if (!meta || meta.last_page <= 1) return meta ? <div className="pager"><span>{meta.total} registro(s)</span></div> : null
  return (
    <div className="pager">
      <span>{meta.total} registro(s) · página {meta.current_page} de {meta.last_page}</span>
      <div>
        <button className="btn btn-ghost" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)} aria-label="Página anterior"><ChevronLeft size={15} /></button>
        <button className="btn btn-ghost" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)} aria-label="Página siguiente"><ChevronRight size={15} /></button>
      </div>
    </div>
  )
}

export function Field({ label, error, children, hint, required }: { label: string; error?: string; hint?: string; children: ReactNode; required?: boolean }) {
  const [feedback, setFeedback] = useState('')
  const mandatory = required ?? Children.toArray(children).some(child => isValidElement<{ required?: boolean }>(child) && child.props.required)
  function showValidity(event: FormEvent<HTMLLabelElement>) {
    const input = event.target
    if (input instanceof HTMLInputElement || input instanceof HTMLSelectElement || input instanceof HTMLTextAreaElement) {
      setFeedback(input.willValidate && !input.validity.valid ? input.validationMessage : '')
    }
  }
  const message = error || feedback
  return (
    <label className="field" onInput={showValidity}>
      <span>{label}{mandatory && <><span className="required-mark" aria-hidden="true"> *</span><span className="sr-only"> (obligatorio)</span></>}</span>
      {children}
      {hint && !message && <small className="field-hint">{hint}</small>}
      {message && <small className="field-error" role="alert">{message}</small>}
    </label>
  )
}

export function KeyValue({ items }: { items: [string, ReactNode][] }) {
  return (
    <dl className="kv">
      {items.map(([key, value]) => <div key={key}><dt>{key}</dt><dd>{value ?? '—'}</dd></div>)}
    </dl>
  )
}

export function Timeline({ items }: { items: { id: number; estado: string; observacion?: string | null; fecha?: string | null; actor?: string | null }[] }) {
  if (!items.length) return <Empty>Sin movimientos registrados.</Empty>
  return (
    <ol className="timeline">
      {items.map((item) => (
        <li key={item.id}>
          <StatusPill estado={item.estado} />
          <div>
            <small>{item.fecha}{item.actor ? ` · ${item.actor}` : ''}</small>
            {item.observacion && <p>{item.observacion}</p>}
          </div>
        </li>
      ))}
    </ol>
  )
}

/** Etapas del expediente; cada enlace lleva a la tarea correspondiente de la pantalla. */
export function WorkflowProgress({ steps, current }: { steps: { label: string; description: string; target?: string }[]; current: number }) {
  return <nav className="workflow-progress" aria-label="Etapas del trámite"><ol>{steps.map((step, index) => <li key={step.label} className={index === current ? 'is-current' : index < current ? 'is-complete' : ''} aria-current={index === current ? 'step' : undefined}>
    {step.target ? <button type="button" onClick={() => { const section = document.getElementById(step.target!); const details = section?.querySelector('details'); if (details) details.open = true; section?.scrollIntoView({ behavior: 'smooth', block: 'start' }) }}><span className="workflow-number">{index + 1}</span><span><strong>{step.label}</strong><small>{step.description}</small></span></button> : <div><span className="workflow-number">{index + 1}</span><span><strong>{step.label}</strong><small>{step.description}</small></span></div>}
  </li>)}</ol></nav>
}

/** Confirmación visible incluso cuando el control guardado queda lejos del encabezado. */
export function ActionFeedback() {
  const [message, setMessage] = useState('')
  useEffect(() => {
    const receive = (event: Event) => setMessage((event as CustomEvent<string>).detail)
    const clear = () => setMessage('')
    window.addEventListener('ueb:success', receive)
    window.addEventListener('hashchange', clear)
    return () => { window.removeEventListener('ueb:success', receive); window.removeEventListener('hashchange', clear) }
  }, [])
  useEffect(() => {
    if (!message) return
    const timer = setTimeout(() => setMessage(''), 7000)
    return () => clearTimeout(timer)
  }, [message])
  if (!message) return null
  return <div className="action-feedback" role="status"><CircleCheck size={20}/><span>{message}</span><button type="button" aria-label="Cerrar confirmación" onClick={()=>setMessage('')}>×</button></div>
}

export function CsvFileInput(props: Omit<InputHTMLAttributes<HTMLInputElement>, 'type'>) {
  return <input {...props} type="file" accept=".csv,text/csv" className={`csv-file-input ${props.className ?? ''}`}/>
}

export function CsvInstructions({ steps, children }: { steps: { title:string; description:string }[]; children?:ReactNode }) {
  return <div className="csv-instructions"><ol>{steps.map((step,index)=><li key={step.title}><span aria-hidden="true">{index+1}</span><div><strong>{step.title}</strong><p>{step.description}</p></div></li>)}</ol><div className="csv-format"><span className="csv-format-badge">CSV UTF-8</span><span>Máximo 1000 filas</span><span>Hasta 2 MB</span><span>Separador: coma o punto y coma</span></div>{children&&<div className="csv-guidance">{children}</div>}</div>
}
