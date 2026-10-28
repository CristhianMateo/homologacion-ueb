'use client'

import { useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react'
import type { PDFDocumentProxy, PDFPageProxy } from 'pdfjs-dist'
import { Move, QrCode } from 'lucide-react'
import { pdfPreview } from '@/lib/api'

export type SignaturePosition = { pagina: number; x1: number; y1: number; x2: number; y2: number }
type Viewport = ReturnType<PDFPageProxy['getViewport']>
type Placement = { left: number; top: number }

export function PdfSignaturePositioner({ id, disabled, onChange, initialPage = 'last' }: { id: number; disabled: boolean; onChange: (position: SignaturePosition | null) => void; initialPage?: 'first' | 'last' }) {
  const container = useRef<HTMLDivElement>(null)
  const canvas = useRef<HTMLCanvasElement>(null)
  const dragging = useRef(false)
  const [document, setDocument] = useState<PDFDocumentProxy | null>(null)
  const [page, setPage] = useState(1)
  const [width, setWidth] = useState(700)
  const [viewport, setViewport] = useState<Viewport | null>(null)
  const [placement, setPlacement] = useState<Placement | null>(null)
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)
  useEffect(() => {
    const element = container.current
    if (!element) return
    const observer = new ResizeObserver(([entry]) => setWidth(Math.min(900, Math.max(200, entry.contentRect.width))))
    observer.observe(element)
    return () => observer.disconnect()
  }, [])
  useEffect(() => {
    let disposed = false
    let loading: ReturnType<typeof import('pdfjs-dist')['getDocument']> | undefined
    setError(''); setDocument(null); setViewport(null); setPlacement(null); onChange(null)
    void (async () => {
      const [pdfjs, blob] = await Promise.all([import('pdfjs-dist'), pdfPreview(`/document-signatures/${id}/signature-source`)])
      if (disposed) return
      pdfjs.GlobalWorkerOptions.workerSrc = `/pdfjs/pdf.worker.min.mjs?v=${pdfjs.version}`
      loading = pdfjs.getDocument({ data: new Uint8Array(await blob.arrayBuffer()), standardFontDataUrl: '/pdfjs/standard_fonts/', cMapUrl: '/pdfjs/cmaps/', cMapPacked: true, wasmUrl: '/pdfjs/wasm/' })
      const pdf = await loading.promise
      if (!disposed) { setDocument(pdf); setPage(initialPage === 'first' ? 1 : pdf.numPages) }
    })().catch(reason => { if (!disposed) setError(reason instanceof Error ? reason.message : 'No se pudo abrir el PDF.') })
    return () => { disposed = true; void loading?.destroy() }
  }, [id, attempt, onChange, initialPage])
  useEffect(() => {
    if (!document || !canvas.current) return
    let disposed = false
    let rendering: ReturnType<PDFPageProxy['render']> | undefined
    setViewport(null); setPlacement(null); onChange(null)
    void (async () => {
      const pdfPage = await document.getPage(page)
      if (disposed || !canvas.current) return
      const base = pdfPage.getViewport({ scale: 1 })
      const view = pdfPage.getViewport({ scale: width / base.width })
      const density = Math.min(window.devicePixelRatio || 1, 2)
      canvas.current.width = Math.floor(view.width * density)
      canvas.current.height = Math.floor(view.height * density)
      rendering = pdfPage.render({ canvas: canvas.current, viewport: view, transform: density === 1 ? undefined : [density, 0, 0, density, 0, 0] })
      await rendering.promise
      if (!disposed) { setError(''); setViewport(view) }
    })().catch(reason => { if (!disposed) setError(reason instanceof Error ? reason.message : 'No se pudo mostrar la página.') })
    return () => { disposed = true; rendering?.cancel() }
  }, [document, page, width, onChange])

  const stampWidth = viewport ? Math.min(260 * viewport.scale, viewport.width - 4) : 260
  const stampHeight = viewport ? Math.min(60 * viewport.scale, viewport.height - 4) : 60
  function place(left: number, top: number) {
    if (!viewport || disabled) return
    const next = { left: Math.max(0, Math.min(viewport.width - stampWidth, left)), top: Math.max(0, Math.min(viewport.height - stampHeight, top)) }
    setPlacement(next)
    const first = viewport.convertToPdfPoint(next.left, next.top)
    const second = viewport.convertToPdfPoint(next.left + stampWidth, next.top + stampHeight)
    const round = (value: number) => Math.round(value * 1000) / 1000
    onChange({ pagina: page, x1: round(Math.min(first[0], second[0])), y1: round(Math.min(first[1], second[1])), x2: round(Math.max(first[0], second[0])), y2: round(Math.max(first[1], second[1])) })
  }
  function point(event: PointerEvent<HTMLDivElement>) {
    if (!viewport) return
    const bounds = event.currentTarget.getBoundingClientRect()
    place((event.clientX - bounds.left) * viewport.width / bounds.width - stampWidth / 2, (event.clientY - bounds.top) * viewport.height / bounds.height - stampHeight / 2)
  }
  function keyboard(event: KeyboardEvent<HTMLButtonElement>) {
    if (!placement || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return
    event.preventDefault()
    const step = event.shiftKey ? 15 : 3
    place(placement.left + (event.key === 'ArrowLeft' ? -step : event.key === 'ArrowRight' ? step : 0), placement.top + (event.key === 'ArrowUp' ? -step : event.key === 'ArrowDown' ? step : 0))
  }
  return <div className="signature-positioner" ref={container}>
    <div className="signature-position-toolbar"><label>Página <select aria-label="Página para colocar la firma" disabled={!document || disabled} value={page} onChange={event => { setPage(Number(event.target.value)); setViewport(null); setPlacement(null); onChange(null) }}>{Array.from({ length: document?.numPages ?? 1 }, (_, index) => <option key={index} value={index + 1}>{index + 1} de {document?.numPages ?? 1}</option>)}</select></label><span><Move size={16} />Haz clic o arrastra para ubicar el sello</span></div>
    {error && <div className="alert alert-error" role="alert">No se pudo mostrar el PDF. {error} <button type="button" className="btn btn-outline" disabled={disabled} onClick={() => setAttempt(value => value + 1)}>Reintentar</button></div>}
    {!viewport && !error && <p role="status">Cargando página del documento…</p>}
    <div className="signature-page-scroll"><div className="signature-page" style={{ width, display: error ? 'none' : undefined }} onPointerDown={event => { if (!viewport || disabled) return; event.preventDefault(); dragging.current = true; event.currentTarget.setPointerCapture(event.pointerId); point(event) }} onPointerMove={event => { if (dragging.current) point(event) }} onPointerUp={event => { dragging.current = false; if (event.currentTarget.hasPointerCapture(event.pointerId)) event.currentTarget.releasePointerCapture(event.pointerId) }} onPointerCancel={() => { dragging.current = false }}>
      <canvas ref={canvas} aria-label={`Página ${page} del documento para ubicar la firma`} />
      {viewport && placement && <button type="button" className="signature-placement" disabled={disabled} aria-label="Posición del sello de firma; usa las flechas para moverlo" onKeyDown={keyboard} style={{ left: `${100 * placement.left / viewport.width}%`, top: `${100 * placement.top / viewport.height}%`, width: `${100 * stampWidth / viewport.width}%`, height: `${100 * stampHeight / viewport.height}%` }}><QrCode aria-hidden="true" /><span>Firma electrónica<small>Titular del certificado · Fecha · QR</small></span></button>}
    </div></div>
    <p className="field-hint" aria-live="polite">{placement ? `Sello colocado en la página ${page}. Puedes arrastrarlo o moverlo con las flechas del teclado.` : 'Selecciona un espacio libre del documento. La firma se insertará en esa posición.'}</p>
  </div>
}
