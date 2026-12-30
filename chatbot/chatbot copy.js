document.addEventListener('DOMContentLoaded',()=>{
 const root=document.getElementById('echoChatbot');if(!root)return;const win=document.getElementById('chatWindow'),open=document.getElementById('chatOpen'),close=document.getElementById('chatClose'),form=document.getElementById('chatForm'),input=document.getElementById('chatInput'),messages=document.getElementById('chatMessages');
 window.ECHOChat={open:()=>{win.classList.add('open');win.setAttribute('aria-hidden','false');input.focus();}};
 open.onclick=window.ECHOChat.open;close.onclick=()=>{win.classList.remove('open');win.setAttribute('aria-hidden','true');};
 document.querySelectorAll('.chat-suggestions button').forEach(b=>b.onclick=()=>{input.value=b.textContent;form.requestSubmit();});
 const add=(text,who)=>{const d=document.createElement('div');d.className='chat-msg '+who;d.textContent=text;messages.appendChild(d);messages.scrollTop=messages.scrollHeight;};
 form.onsubmit=async e=>{e.preventDefault();const msg=input.value.trim();if(!msg)return;add(msg,'user');input.value='';const loading=document.createElement('div');loading.className='chat-msg bot loading';loading.textContent='Thinking…';messages.appendChild(loading);
 try{const r=await fetch('chatbot/chatbot-response.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({message:msg,csrf:window.ECHO_CSRF||''})});const data=await r.json();loading.remove();add(data.response||'I could not answer that right now.','bot');}catch(_){loading.remove();add('The assistant is temporarily unavailable.','bot');}};
});
