document.addEventListener('DOMContentLoaded',()=>{
 const menu=document.getElementById('mobileMenu'),sidebar=document.getElementById('sidebar');
 if(menu&&sidebar)menu.onclick=()=>sidebar.classList.toggle('open');
 document.querySelectorAll('[data-confirm]').forEach(el=>el.addEventListener('click',e=>{if(!confirm(el.dataset.confirm))e.preventDefault();}));
 window.showToast=(message,type='info')=>{const t=document.createElement('div');t.className='toast '+type;t.textContent=message;document.body.appendChild(t);setTimeout(()=>t.remove(),3200);};
});
