import http from 'node:http'
import fs from 'node:fs'
import path from 'node:path'
const server=http.createServer((req,res)=>{
 const name=new URL(req.url,'http://localhost').pathname.slice(1)||'index.html'
 if(!/^[\w./-]+$/.test(name)||name.includes('..')||!fs.statSync('dist/'+name,{throwIfNoEntry:false})?.isFile()){res.writeHead(404).end();return}
 res.setHeader('Content-Type',({'.html':'text/html; charset=utf-8','.js':'text/javascript','.wasm':'application/wasm','.css':'text/css','.svg':'image/svg+xml','.woff2':'font/woff2'})[path.extname(name)]||'application/octet-stream')
 fs.createReadStream('dist/'+name).pipe(res)
})

const host='127.0.0.1'
let port=Number(process.env.DEMO_PORT||4178)
server.on('listening',()=>console.log(`http://${host}:${port}/`))
server.on('error',async error=>{
 if(error.code==='EADDRINUSE'){
   const url=`http://${host}:${port}/`
   try{
     const response=await fetch(url,{redirect:'error',signal:AbortSignal.timeout(1000)})
     if(response.ok && await response.text()===fs.readFileSync('dist/index.html','utf8')){
       console.log('데모가 이미 실행 중입니다. '+url)
       return
     }
   }catch{
     // The port may belong to a non-HTTP application.
   }
   if(!process.env.DEMO_PORT && port<4188){
     server.listen(++port,host)
     return
   }
 }
 console.error('서버를 시작할 수 없습니다.',error.message)
 process.exitCode=1
})
server.listen(port,host)
