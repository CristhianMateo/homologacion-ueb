export function BrandMark({ compact = false }: { compact?: boolean }) {
  if (!compact) return <div className="brand-mark official-brand"><img src="/LOGO%20UEB.webp" width={172} height={36} alt="Universidad Estatal de Bolívar" /></div>

  return <div className="brand-mark"><div className="brand-shield" aria-hidden="true">UEB</div></div>
}
