'use client'

import type { ReactNode } from 'react'
import { GraduationCap, MapPin, ShieldCheck } from 'lucide-react'
import styles from '@/app/login.module.css'

export function AuthLayout({ children, contentId = 'acceso', titleId = 'ueb-welcome-title' }: { children: ReactNode; contentId?: string; titleId?: string }) {
  return (
    <main className={styles.page}>
      <a className={styles.skipLink} href={`#${contentId}`}>Ir al formulario de acceso</a>
      <section className={styles.story} aria-labelledby="ueb-hero-title">
        <div className={styles.storyTop}>
          <img className={styles.logo} src="/images/ueb-logo-transparent.png" alt="Universidad Estatal de Bolívar" width="250" height="53" />
          <span className={styles.edition}>PORTAL ACADÉMICO <span>UEB / EC</span></span>
        </div>
        <div className={styles.storyCopy}>
          <p className={styles.eyebrow}><span /> TU EXPERIENCIA TIENE VALOR</p>
          <h1 id="ueb-hero-title">Tu próximo{' '}<br />capítulo empieza{' '}<br /><em>aquí.</em><span className={styles.titleDot} aria-hidden="true">↗</span></h1>
          <p className={styles.description}>Lo que aprendiste es parte de lo que viene.{' '}<br />Dale continuidad a tu formación con la UEB.</p>
        </div>
        <div className={styles.photograph} aria-hidden="true">
          <img src="/images/ueb-campus.png" alt="" />
        </div>
        <div className={styles.storyBottom}>
          <div className={styles.photoCaption}><span className={styles.captionIcon}><GraduationCap size={22} /></span><div><strong>Tu futuro se construye aquí.</strong><span>Campus matriz · Universidad Estatal de Bolívar</span></div></div>
          <div className={styles.location}><span><MapPin size={12} /> Guaranda, Ecuador</span><span>UNIVERSIDAD PÚBLICA · FUTURO COMPARTIDO</span></div>
        </div>
      </section>
      <section className={styles.access} aria-labelledby={titleId}>
        <header className={styles.accessTop}><span className={styles.portalLabel}>SISTEMA DE HOMOLOGACIÓN<br /><strong>Y RECONOCIMIENTO</strong></span><span className={styles.secureBadge}><span /> Acceso institucional</span></header>
        {children}
        <footer className={styles.footer}><span>© {new Date().getFullYear()} Universidad Estatal de Bolívar</span><span className={styles.footerMark}>TU FUTURO, EN MOVIMIENTO <span aria-hidden="true">↗</span></span></footer>
      </section>
    </main>
  )
}

export function AuthCardHeader({ icon = <GraduationCap size={25} strokeWidth={1.6} /> }: { icon?: ReactNode }) {
  return <div className={styles.cardHeader}>
    <span className={styles.cardWatermark} aria-hidden="true">UEB</span>
    <div className={styles.welcomeIcon}>{icon}</div>
    <div className={styles.cardHeaderCopy}><span>UNIVERSIDAD ESTATAL DE BOLÍVAR</span><strong>Tu espacio académico</strong></div>
    <ShieldCheck className={styles.cardHeaderSeal} size={25} strokeWidth={1.4} aria-hidden="true" />
  </div>
}
