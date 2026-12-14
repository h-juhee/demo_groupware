import fs from 'node:fs'
import {build} from 'esbuild'
fs.mkdirSync('dist',{recursive:true})
copy('assets','dist/assets',{recursive:true})
copy('index.html','dist/index.html')
copy('login.html','dist/login.html')
const fonts='node_modules/pretendard/dist/web/static/'
for(const file of ['pretendard.css','woff2','woff']) copy(fonts+file,'dist/assets/'+file,{recursive:true})
for(const pkg of ['universal','web-8-3'])copy('node_modules/@php-wasm/'+pkg+'/LICENSE','dist/'+pkg+'-LICENSE.txt')
const files={}
for(const file of [
  "actions.php",
  "approval-policy.php",
  "attendance-views.php",
  "attendance.php",
  "bootstrap.php",
  "domain.php",
  "downloads.php",
  "index.php",
  "leave-calendar.php",
  "schema.sql",
  "seed.php",
  "sheet.php",
  "ui.php",
  "views.php"
])files[file]=fs.readFileSync('templates/'+file,'utf8')
await build({entryPoints:['main.js'],external:['worker_threads','events'],bundle:true,minify:true,format:'esm',outfile:'dist/client.js',loader:{'.wasm':'file'},define:{TEMPLATES:JSON.stringify(files)}})

function copy(a,b){if(fs.statSync(a).isDirectory()){fs.mkdirSync(b,{recursive:true});for(let f of fs.readdirSync(a))copy(a+'/'+f,b+'/'+f)}else fs.writeFileSync(b,fs.readFileSync(a))}
