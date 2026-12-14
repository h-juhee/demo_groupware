import {chromium} from 'playwright-core'
const browser=await chromium.launch({channel:'msedge',headless:true})
try{
const p=await browser.newPage()
const problems=[]
const origin='http://127.0.0.1:'+ (process.env.DEMO_PORT||4178)
await p.route('**/*', route=>{
 const u=new URL(route.request().url())
 if(u.origin===origin && route.request().method()==='GET' && [...u.searchParams.keys()].every(key=>key==='v'))return route.continue()
 problems.push(u.href);return route.abort()
})
p.on('pageerror',e=>problems.push(e.message))
p.on('response',r=>{if(!r.ok())problems.push(r.url())})
p.on('console',m=>console.log(m.text().slice(0,400)))
p.on('pageerror',e=>console.log(e.message,e.stack?.slice(0,280)))
p.on('request',r=>{if(!r.url().startsWith(origin+'/')&&!r.url().startsWith('data:'))console.log('external',r.url())})
p.on('response',r=>{if(!r.ok())console.log(r.status(),r.url())})
await p.goto(origin+'/')
p.setDefaultTimeout(30000);await import('./steps.mjs').then(m=>m.default(p))
if(problems.length)throw Error(problems.join('\n'))
console.log('Network and runtime checks passed')
}finally{await browser.close()}
