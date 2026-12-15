'use strict';
const assert=require('node:assert/strict');
const {normalizarMacTexto}=require('../assets/js/mac_ui.js');
const casos=require('./mac_casos.json');
for(const c of casos){const r=normalizarMacTexto(c.entrada);assert.equal(r,c.invalida?null:(c.esperado??''));if(r)assert.equal(normalizarMacTexto(r),r);}
console.log('OK: navegador y servidor comparten los casos de formato MAC.');
