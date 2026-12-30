document.addEventListener('DOMContentLoaded',()=>{
 const login=document.getElementById('loginForm');if(login)login.addEventListener('submit',e=>{const email=login.querySelector('[name=email]').value.trim(),pass=login.querySelector('[name=password]').value;if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)||!pass){e.preventDefault();alert('Please enter a valid email and password.');}});
 const reg=document.getElementById('registerForm');if(reg)reg.addEventListener('submit',e=>{const p=document.getElementById('regPassword').value,c=document.getElementById('confirmPassword').value;if(p.length<8||p!==c){e.preventDefault();alert(p.length<8?'Password must be at least 8 characters.':'Passwords do not match.');}});
});
