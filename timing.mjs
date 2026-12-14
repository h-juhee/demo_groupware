import {chromium} from 'playwright-core'
const browser=await chromium.launch({channel:'msedge'})
try{
for(let i=0;i<3;i++){
 const p=await browser.newPage()
 p.on('pageerror',e=>console.error(e.message))
 await p.addInitScript(()=>{
  if(self===top)return
  function check(){
   const field=document.querySelector('select[name=email]')
   if(field?.offsetWidth)parent.visibleAt=parent.performance.now()
   else requestAnimationFrame(check)
  }
  requestAnimationFrame(check)
 })
 await p.goto('http://127.0.0.1:4178/',{waitUntil:'commit'})
 await p.waitForFunction(()=>window.visibleAt)
 const frame=p.frameLocator('iframe')
 console.log('visible ms',await p.evaluate(()=>Math.round(visibleAt)))
 await frame.locator('select[name=email]').selectOption('admin')
 await frame.locator('button[type=submit]').click()
 await frame.locator('#sidebar').waitFor({state:'attached'})
 console.log('dashboard ms',await p.evaluate(()=>Math.round(performance.now())))
 await p.close()
}
}finally{await browser.close()}
