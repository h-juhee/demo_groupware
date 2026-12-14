export async function start(php,files){
 php.mkdir('/ui')
 for(const [file,content] of Object.entries(files))php.writeFile('/ui/'+file,content)
 window.demoURL=location.origin+location.pathname
 let frame=document.querySelector('iframe')
 // Keep the SQL database and all uploads inside this tab's virtual filesystem.
 async function request(url,options={}){
   const target=new URL(url,location.href)
   if(target.origin!==location.origin)throw Error('Invalid URL')
   const headers={'host':'localhost','user-agent':navigator.userAgent,...options.headers}
   let body
   if(options.body){
     const data=new FormData()
     for(const [key,value] of options.body)data.append(key,value)
     const encoded=new Response(data)
     headers['content-type']=encoded.headers.get('content-type')
     body=new Uint8Array(await encoded.arrayBuffer())
   }
   const result=await php.run({scriptPath:'/ui/index.php',relativeUri:'/index.php'+target.search,method:body?'POST':'GET',headers,body})
   if(result.errors)console.warn(result.errors)
   return result
 }
 window.localRequest=async(url,options)=>{
   const res=await request(url,options)
   return new Response(res.bytes,{status:res.httpStatusCode,headers:{"content-type":res.headers["content-type"]?.[0]??"application/octet-stream"}})
 }
 window.navigate=async(url,data=null,replace=false)=>{
   const target=new URL(url,location.href)
   const res=await request(target,{body:data})
   if(res.headers.location)return navigate(res.headers.location[0],null,replace)
   const attachment=res.headers['content-disposition']?.[0]
   if(attachment){
     const a=document.createElement('a')
     a.download=decodeURIComponent(attachment.split("''").pop())
     a.href=URL.createObjectURL(new Blob([res.bytes]))
     a.click()
     setTimeout(()=>URL.revokeObjectURL(a.href),5000)
     return
   }
   // Keep filters and form context out of HTTP requests on reload.
   window.demoURL=target.href
   history[replace?'replaceState':'pushState']({url:target.href},'',location.pathname)
   const next=document.createElement('iframe')
   next.title=frame.title
   frame.replaceWith(next)
   frame=next
   frame.onload=()=>{if(target.hash)frame.contentDocument.getElementById(target.hash.slice(1))?.scrollIntoView()}
   frame.srcdoc=res.text
 }
 window.onpopstate=event=>navigate(event.state?.url||location.href,null,true)
 // Initialize the session without replacing the form the visitor is editing.
 const initial=await request(location.href)
 const login=new DOMParser().parseFromString(initial.text,'text/html')
 const csrf=login.querySelector('input[name="csrf"]')?.value
 if(!csrf)throw Error('Login session unavailable')
 if(!frame.contentDocument?.querySelector('.login-form')){
   await new Promise(resolve=>frame.addEventListener('load',resolve,{once:true}))
 }
 frame.contentDocument.querySelector('input[name="csrf"]').value=csrf
}
