window.addEventListener('click',event=>{
 const a=event.target.closest('a[href]')
 if(!a||event.defaultPrevented)return
 event.preventDefault()
 parent.navigate(a.href)
})
window.addEventListener('submit',event=>{
 if(event.defaultPrevented)return
 event.preventDefault()
 const form=event.target
 const data=new FormData(form,event.submitter)
 const url=new URL(form.getAttribute('action')||(parent.demoURL || parent.location.href),(parent.demoURL || parent.location.href))
 if(form.method==='get')url.search=new URLSearchParams(data)
 parent.navigate(url,form.method==='post'?data:null)
})
