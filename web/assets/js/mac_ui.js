(() => {
    'use strict';
    function normalizarMacTexto(valor) {
        const texto=String(valor??'').replace(/\s+/gu,'').toUpperCase();
        if(!texto)return '';
        if(!/^(?:[0-9A-F]{12}|[0-9A-F]{2}(?:[:-][0-9A-F]{2}){5}|[0-9A-F]{4}(?:\.[0-9A-F]{4}){2})$/.test(texto))return null;
        return texto.replace(/[:.-]/g,'').match(/../g).join(':');
    }
    if(typeof module!=='undefined'&&module.exports)module.exports={normalizarMacTexto};
    if(typeof document==='undefined')return;
    function iniciar(){
        for(const input of document.querySelectorAll('input[name="mac"],input[data-mac]')){
            const feedback=document.createElement('div');feedback.className='invalid-feedback';feedback.id=(input.id||'mac')+'-formato-error';feedback.textContent='Introduce 12 dígitos hexadecimales. Ejemplo: AA:BB:CC:DD:EE:FF.';input.after(feedback);
            input.setAttribute('aria-describedby',((input.getAttribute('aria-describedby')||'')+' '+feedback.id).trim());
            function validar(mostrar=false,formatear=false){
                const normal=normalizarMacTexto(input.value),invalida=normal===null;
                input.setCustomValidity(invalida?feedback.textContent:'');
                if(mostrar||input.classList.contains('is-invalid')){input.classList.toggle('is-invalid',invalida);if(invalida)input.setAttribute('aria-invalid','true');else input.removeAttribute('aria-invalid');}
                if(formatear&&!invalida&&input.value!==normal){input.value=normal;input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));}
            }
            input.addEventListener('input',()=>validar());input.addEventListener('blur',()=>validar(true,true));input.addEventListener('invalid',()=>validar(true));
            input.form?.addEventListener('submit',()=>validar(true,true),true);validar();
        }
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',iniciar);else iniciar();
})();
