import { cp, mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'

const source = new URL('../node_modules/pdfjs-dist/', import.meta.url)
const destination = new URL('../public/pdfjs/', import.meta.url)
await mkdir(destination, { recursive: true })
for (const entry of ['build/pdf.worker.min.mjs', 'standard_fonts', 'cmaps', 'wasm']) {
  const target = entry.startsWith('build/') ? 'pdf.worker.min.mjs' : entry
  await cp(fileURLToPath(new URL(entry, source)), fileURLToPath(new URL(target, destination)), { recursive: true })
}
