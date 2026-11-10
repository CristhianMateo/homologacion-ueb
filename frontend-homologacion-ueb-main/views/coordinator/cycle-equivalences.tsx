'use client'

import { useMemo, useState } from 'react'
import { ArrowRight, Award } from 'lucide-react'

export type CycleSubject = { id: number; codigo_asignatura: string; nombre_asignatura: string; numero_creditos: number; nivel_ciclo?: number | string }
export type CycleRow = { originId: number; targetId: number | null; kind: 'codigo' | 'nombre' | 'parcial' | 'manual' | 'ninguna'; grade: string; similarity: string; confirmed: boolean }
export type CyclePayload = { ciclo_origen: string; ciclo_destino: string; equivalencias: { asignatura_origen_id: number; asignatura_destino_id: number; calificacion_origen?: number; porcentaje_coincidencia?: number }[] }

const STOP = new Set(['de', 'del', 'la', 'las', 'los', 'el', 'y', 'e', 'en', 'para', 'con', 'a'])
const LEVEL = /^(i{1,3}|iv|vi{0,3}|ix|x|\d+)$/

const normalize = (text: string) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim()
const tokens = (text: string) => normalize(text).split(' ').filter(token => token && !STOP.has(token))
const levelOf = (list: string[]) => { const last = list[list.length - 1]; return last && LEVEL.test(last) ? last : null }

/** Propone parejas por código y nombre. Nunca por posición ni por cantidad de materias. */
export function proposeCycle(origins: CycleSubject[], targets: CycleSubject[]): CycleRow[] {
  const candidates: { o: number; t: number; kind: CycleRow['kind']; score: number }[] = []
  for (const o of origins) {
    const oTokens = tokens(o.nombre_asignatura)
    for (const t of targets) {
      const tTokens = tokens(t.nombre_asignatura)
      const sameCode = normalize(o.codigo_asignatura) !== '' && normalize(o.codigo_asignatura) === normalize(t.codigo_asignatura)
      const sameName = oTokens.length > 0 && oTokens.join(' ') === tTokens.join(' ')
      if (sameName) { candidates.push({ o: o.id, t: t.id, kind: sameCode ? 'codigo' : 'nombre', score: sameCode ? 4 : 3 }); continue }
      if (sameCode) { candidates.push({ o: o.id, t: t.id, kind: 'parcial', score: 2 }); continue }
      const oLevel = levelOf(oTokens), tLevel = levelOf(tTokens)
      if (oLevel && tLevel && oLevel !== tLevel) continue
      const oWords = new Set(oTokens.filter(token => !LEVEL.test(token) && token.length > 2))
      const tWords = new Set(tTokens.filter(token => !LEVEL.test(token) && token.length > 2))
      const overlap = [...oWords].filter(word => tWords.has(word)).length
      const ratio = overlap / Math.max(1, Math.min(oWords.size, tWords.size))
      if (overlap > 0 && ratio >= 0.5) candidates.push({ o: o.id, t: t.id, kind: 'parcial', score: 1 + ratio / 2 })
    }
  }
  candidates.sort((a, b) => b.score - a.score)
  const takenOrigins = new Set<number>(), takenTargets = new Set<number>(), chosen = new Map<number, { t: number; kind: CycleRow['kind'] }>()
  for (const c of candidates) {
    if (takenOrigins.has(c.o) || takenTargets.has(c.t)) continue
    takenOrigins.add(c.o); takenTargets.add(c.t); chosen.set(c.o, { t: c.t, kind: c.kind })
  }
  return origins.map(o => ({ originId: o.id, targetId: chosen.get(o.id)?.t ?? null, kind: chosen.get(o.id)?.kind ?? 'ninguna', grade: '', similarity: '', confirmed: false }))
}

type Props = {
  sources: CycleSubject[]
  destinations: CycleSubject[]
  usedOrigins: Set<number>
  usedTargets: Set<number | undefined>
  recognition: boolean
  registeredNotes: boolean
  registryGrades: Record<number, string>
  criterion: { minimo: number; inclusivo: boolean }
  initialCycle?: number | null
  busy: boolean
  onSave: (payload: CyclePayload) => Promise<boolean>
}

export function CycleEquivalences({ sources, destinations, usedOrigins, usedTargets, recognition, registeredNotes, registryGrades, criterion, initialCycle, busy, onSave }: Props) {
  const cyclesOf = (list: CycleSubject[]) => Array.from(new Set(list.map(a => String(a.nivel_ciclo ?? '')).filter(Boolean))).sort((a, b) => a.localeCompare(b, 'es', { numeric: true }))
  const preset = (list: CycleSubject[]) => initialCycle && cyclesOf(list).includes(String(initialCycle)) ? String(initialCycle) : ''
  const [originCycle, setOriginCycle] = useState(() => preset(sources))
  const [destinationCycle, setDestinationCycle] = useState(() => preset(destinations))
  const [rows, setRows] = useState<CycleRow[] | null>(null)
  const [bulkSimilarity, setBulkSimilarity] = useState('')
  const [selOrigins, setSelOrigins] = useState<number[]>([])
  const [selTargets, setSelTargets] = useState<number[]>([])

  const originList = useMemo(() => sources.filter(a => String(a.nivel_ciclo ?? '') === originCycle && !usedOrigins.has(a.id)), [sources, originCycle, usedOrigins])
  const targetList = useMemo(() => destinations.filter(a => String(a.nivel_ciclo ?? '') === destinationCycle && !usedTargets.has(a.id)), [destinations, destinationCycle, usedTargets])
  const originById = (id: number) => sources.find(a => a.id === id)
  const targetById = (id: number | null) => destinations.find(a => a.id === id)

  const update = (originId: number, patch: Partial<CycleRow>) => setRows(current => current?.map(row => row.originId === originId ? { ...row, ...patch } : row) ?? null)
  const gradeOf = (row: CycleRow) => registeredNotes && registryGrades[row.originId] !== undefined ? registryGrades[row.originId] : row.grade

  const problem = (row: CycleRow): string | null => {
    const target = targetById(row.targetId), origin = originById(row.originId)
    if (!target || !origin) return null
    if (Number(origin.numero_creditos) < Number(target.numero_creditos)) return 'Créditos de origen insuficientes: resuélvela individualmente (por ejemplo, dos a una).'
    const grade = gradeOf(row)
    if (grade === '' || Number(grade) < 0 || Number(grade) > 10) return 'Escribe la nota de origen (0 a 10).'
    if (!recognition) {
      const value = Number(row.similarity)
      if (row.similarity === '' || value > 100 || (criterion.inclusivo ? value < criterion.minimo : value <= criterion.minimo)) return `Indica una similitud ${criterion.inclusivo ? 'mínima de' : 'mayor a'} ${criterion.minimo} % (máximo 100 %).`
    }
    return null
  }
  const statusOf = (row: CycleRow) => {
    if (!row.targetId) return { label: 'Pendiente', tone: 'pending' }
    if (row.confirmed) return { label: 'Confirmada', tone: 'ok' }
    if (row.kind === 'parcial') return { label: 'Requiere revisión', tone: 'review' }
    return { label: 'Por confirmar', tone: 'draft' }
  }

  const validRows = rows?.filter(row => row.targetId && !problem(row)) ?? []
  const confirmedRows = rows?.filter(row => row.confirmed && row.targetId && !problem(row)) ?? []
  const pendingCount = (rows?.length ?? 0) - confirmedRows.length
  const unmatchedTargets = rows ? targetList.filter(t => selTargets.includes(t.id) && !rows.some(row => row.targetId === t.id)) : []

  const save = async () => {
    const ok = await onSave({
      ciclo_origen: originCycle, ciclo_destino: destinationCycle,
      equivalencias: confirmedRows.map(row => ({
        asignatura_origen_id: row.originId, asignatura_destino_id: row.targetId as number,
        ...(registeredNotes && registryGrades[row.originId] !== undefined ? {} : { calificacion_origen: Number(row.grade) }),
        ...(recognition ? {} : { porcentaje_coincidencia: Number(row.similarity) }),
      })),
    })
    if (ok) setRows(null)
  }

  const chooseOriginCycle = (value: string) => { setOriginCycle(value); setSelOrigins([]); setRows(null) }
  const chooseDestinationCycle = (value: string) => { setDestinationCycle(value); setSelTargets([]); setRows(null) }
  const toggle = (list: number[], set: (value: number[]) => void, id: number, on: boolean) => set(on ? [...list, id] : list.filter(x => x !== id))
  const allOrigins = originList.length > 0 && originList.every(a => selOrigins.includes(a.id))
  const allTargets = targetList.length > 0 && targetList.every(a => selTargets.includes(a.id))
  const prepareSelected = () => setRows(proposeCycle(originList.filter(a => selOrigins.includes(a.id)), targetList.filter(a => selTargets.includes(a.id))))
  const selectedTargetList = targetList.filter(a => selTargets.includes(a.id))
  const side = (kind: 'origin' | 'target') => {
    const isOrigin = kind === 'origin'
    const list = isOrigin ? originList : targetList, selected = isOrigin ? selOrigins : selTargets, all = isOrigin ? allOrigins : allTargets
    const cycle = isOrigin ? originCycle : destinationCycle, cycles = cyclesOf(isOrigin ? sources : destinations)
    const choose = isOrigin ? chooseOriginCycle : chooseDestinationCycle, setSelected = isOrigin ? setSelOrigins : setSelTargets
    return <fieldset disabled={busy} className="curriculum-side origin-subjects">
      <legend>{isOrigin ? 'Origen · malla antigua' : 'Destino · malla nueva'}</legend>
      <p className="field-hint">{isOrigin ? 'Selecciona las materias del ciclo antiguo que quieres comparar.' : 'Selecciona las materias del ciclo nuevo contra las que se compararán.'}</p>
      <label className="field"><span>{isOrigin ? 'Consultar ciclo de origen' : 'Consultar ciclo de destino'}</span><select aria-label={isOrigin ? 'Ciclo de origen para equivalencias' : 'Ciclo de destino para equivalencias'} value={cycle} onChange={e => choose(e.target.value)}><option value="">Selecciona un ciclo</option>{cycles.map(c => <option key={c} value={c}>Ciclo {c}</option>)}</select></label>
      <label className="cycle-select-all"><input type="checkbox" aria-label={isOrigin ? 'Seleccionar todas las materias de origen' : 'Seleccionar todas las materias de destino'} checked={all} disabled={!list.length} onChange={e => setSelected(e.target.checked ? list.map(a => a.id) : [])} /><span>Seleccionar todas ({list.length})</span></label>
      <p className="field-hint">{list.length} materia(s) disponibles · {selected.length} seleccionada(s).</p>
      <div className="curriculum-subject-list">{list.map(a => <div key={a.id} className={`subject-option${selected.includes(a.id) ? ' selected' : ''}`}><label><input type="checkbox" checked={selected.includes(a.id)} onChange={e => toggle(selected, setSelected, a.id, e.target.checked)} /><span><strong>{a.codigo_asignatura} · {a.nombre_asignatura}</strong><small>{a.numero_creditos} créditos · Ciclo {a.nivel_ciclo ?? 'N/R'}{isOrigin && registeredNotes ? registryGrades[a.id] !== undefined ? ` · Nota registrada: ${registryGrades[a.id]}` : ' · Sin nota registrada' : ''}</small></span></label></div>)}</div>
      {cycle && !list.length && <p className="field-hint">No hay materias disponibles en este ciclo (todas están utilizadas).</p>}
    </fieldset>
  }

  return <div className="cycle-equivalences">
    {!rows && <>
      <div className="comparison-selection"><strong>Equivalencias por ciclo</strong><p>Selecciona las materias de cada ciclo (puedes marcar todas). El sistema propone parejas por código y nombre; luego revisas y confirmas cada una. No se empareja por posición ni por cantidad de materias.</p></div>
      <div className="curriculum-comparison">{side('origin')}{side('target')}</div>
      <div className="form-actions"><span className="field-hint">{selOrigins.length} de origen · {selTargets.length} de destino seleccionadas.</span><button type="button" className="btn btn-primary" disabled={busy || !selOrigins.length || !selTargets.length} onClick={prepareSelected}>Preparar equivalencias del ciclo</button></div>
    </>}
    {rows && <>
      <div className="form-actions"><button type="button" className="btn btn-outline" disabled={busy} onClick={() => setRows(null)}>← Volver a la selección</button></div>
      <p className="field-hint" role="status">{rows.filter(r => r.targetId).length} de {rows.length} materia(s) con propuesta · {confirmedRows.length} confirmada(s) · {pendingCount} por resolver. Las pendientes se resuelven individualmente, incluso con «Dos a una».</p>
      {!recognition && <label className="field"><span>Completar la similitud vacía (%)</span><input type="number" aria-label="Similitud para filas sin porcentaje" min={criterion.minimo} max={100} step="0.01" placeholder={`Mínimo ${criterion.minimo}`} value={bulkSimilarity} onChange={e => setBulkSimilarity(e.target.value)} onBlur={() => { if (bulkSimilarity !== '') setRows(current => current?.map(row => row.targetId && row.similarity === '' ? { ...row, similarity: bulkSimilarity } : row) ?? null) }} /></label>}
      <label className="cycle-select-all"><input type="checkbox" aria-label="Seleccionar todas las equivalencias válidas" checked={validRows.length > 0 && validRows.every(r => r.confirmed)} disabled={busy || !validRows.length} onChange={e => setRows(current => current?.map(row => row.targetId && !problem(row) ? { ...row, confirmed: e.target.checked } : e.target.checked ? row : { ...row, confirmed: false }) ?? null)} /><span>Confirmar todas las equivalencias válidas ({validRows.length})</span></label>
      <ul className="cycle-list" aria-label="Equivalencias propuestas del ciclo">{rows.map(row => {
        const origin = originById(row.originId), target = targetById(row.targetId), status = statusOf(row), issue = problem(row)
        const taken = new Set(rows.filter(r => r.originId !== row.originId && r.targetId).map(r => r.targetId))
        const registered = registeredNotes && registryGrades[row.originId] !== undefined
        const grade = gradeOf(row)
        const gradeOk = grade !== '' && Number(grade) >= 0 && Number(grade) <= 10
        return <li key={row.originId} className={`cycle-card cycle-card-${status.tone}`}>
          <div className="cycle-card-check"><input type="checkbox" aria-label={`Confirmar equivalencia de ${origin?.nombre_asignatura}`} checked={row.confirmed} disabled={busy || !row.targetId || !!issue} onChange={e => update(row.originId, { confirmed: e.target.checked })} /></div>
          <div className="cycle-card-side">
            <strong>{origin?.nombre_asignatura}</strong>
            <small>{origin?.codigo_asignatura} · {origin?.numero_creditos} créditos · Ciclo {origin?.nivel_ciclo}</small>
            {row.targetId ? <label className="cycle-grade"><span>Nota de origen</span><input type="number" aria-label={`Nota de ${origin?.nombre_asignatura}`} readOnly={registered} min="0" max="10" step="0.01" placeholder="0 a 10" value={grade} onChange={e => update(row.originId, { grade: e.target.value, confirmed: false })} />{registered ? <small>Registrada antes del proceso</small> : registeredNotes ? <small>Sin nota registrada: escríbela aquí</small> : null}</label> : null}
          </div>
          <div className="cycle-card-arrow" aria-hidden="true"><ArrowRight size={20} /></div>
          <div className="cycle-card-side">
            <select aria-label={`Materia nueva para ${origin?.nombre_asignatura}`} disabled={busy} value={row.targetId ?? ''} onChange={e => update(row.originId, { targetId: e.target.value ? Number(e.target.value) : null, kind: e.target.value ? 'manual' : 'ninguna', confirmed: false })}><option value="">Sin correspondencia</option>{selectedTargetList.filter(t => !taken.has(t.id)).map(t => <option key={t.id} value={t.id}>{t.codigo_asignatura} · {t.nombre_asignatura} ({t.numero_creditos} cr.)</option>)}</select>
            {target && <small>{target.codigo_asignatura} · {target.numero_creditos} créditos · Ciclo {target.nivel_ciclo}</small>}
            {target && <span className="destination-grade-badge" role="status"><Award size={15} aria-hidden="true" />Nota para la malla nueva: {gradeOk ? Number(grade).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—'}</span>}
            {!recognition && row.targetId ? <label className="cycle-grade"><span>Similitud (%)</span><input type="number" aria-label={`Similitud de ${origin?.nombre_asignatura}`} min={criterion.minimo} max="100" step="0.01" value={row.similarity} onChange={e => update(row.originId, { similarity: e.target.value, confirmed: false })} /></label> : null}
          </div>
          <div className="cycle-card-status"><strong className={`cycle-status cycle-status-${status.tone}`}>{status.label}</strong>{row.targetId && issue && <small role="alert">{issue}</small>}</div>
        </li>
      })}</ul>
      {unmatchedTargets.length > 0 && <p className="field-hint">Materias nuevas seleccionadas sin correspondencia (pendientes): {unmatchedTargets.map(t => `${t.codigo_asignatura} · ${t.nombre_asignatura}`).join('; ')}.</p>}
      <div className="form-actions"><button type="button" className="btn btn-primary" disabled={busy || !confirmedRows.length} onClick={() => void save()}>{busy ? 'Guardando…' : `Guardar ${confirmedRows.length} equivalencia(s) confirmada(s)`}</button></div>
    </>}
  </div>
}
