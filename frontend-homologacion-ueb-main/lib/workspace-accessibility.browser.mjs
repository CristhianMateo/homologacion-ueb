import { test } from 'node:test'
import assert from 'node:assert/strict'
import { withBrowser } from './browser-harness.mjs'

const mock=`const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{
 const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
 if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Administrador',roles:['administrador'],cuenta_activa:true}});
 if(path==='/admin/catalogs')return Response.json({data:{facultades:[],carreras:[]}});
 return Response.json({data:[],sin_leer:0,current_page:1,last_page:1,total:0});};`

test('preferencias autenticadas: claro por defecto, tema guardado y restablecimiento', {timeout:60000},async()=>{
 await withBrowser(mock,'importar-estudiantes',async({until,evaluate,send})=>{
  await until("document.querySelector('.accessibility-preferences')&&document.documentElement.dataset.theme==='light'")
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'}]})
  assert.equal(await evaluate('document.documentElement.dataset.theme'),'light')
  assert.equal(await evaluate("document.querySelector('.accessibility-preferences summary').getBoundingClientRect().width<=44"),true)
  await evaluate("document.querySelector('.accessibility-preferences summary').click()")
  await evaluate("Array.from(document.querySelectorAll('.theme-options button')).find(b=>b.textContent==='Oscuro').click()")
  await until("document.documentElement.dataset.theme==='dark'")
  await send('Page.reload')
  await until("document.querySelector('.accessibility-preferences')&&document.documentElement.dataset.theme==='dark'")
  await evaluate("document.querySelector('.accessibility-preferences summary').click()")
  await evaluate("document.querySelector('.accessibility-options input').click()")
  await until("document.documentElement.classList.contains('a11y-large-text')")
  await evaluate("document.querySelector('.accessibility-options .btn').click()")
  await until("document.documentElement.dataset.theme==='light'&&!document.documentElement.classList.contains('a11y-large-text')")
  await evaluate("document.querySelector('.accessibility-preferences summary').focus()")
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape'})
  assert.equal(await evaluate("document.querySelector('.accessibility-preferences').open"),false)
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true})
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
 })
})

test('al cerrar sesión desaparecen las preferencias y el acceso queda claro', {timeout:60000},async()=>{
 await withBrowser(mock,'importar-estudiantes',async({until,evaluate})=>{
  await until("document.querySelector('.accessibility-preferences')")
  await evaluate("document.querySelector('.accessibility-preferences summary').click()")
  await evaluate("Array.from(document.querySelectorAll('.theme-options button')).find(b=>b.textContent==='Oscuro').click()")
  await until("document.documentElement.dataset.theme==='dark'")
  await evaluate("document.querySelector('.logout').click()")
  await until("document.querySelector('.ueb-welcome-body')")
  assert.equal(await evaluate("document.querySelector('.accessibility-preferences')===null"),true)
  assert.equal(await evaluate("document.documentElement.dataset.theme??'light'"),'light')
 })
})
