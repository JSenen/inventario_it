<?php
/** MAC de 48 bits. Valida la forma, sin imponer unicidad ni tipo de interfaz. */
function normalizarMac($valor): ?string
{
    if ($valor===null) return null;
    if (!is_string($valor)||strlen($valor)>256) throw new InvalidArgumentException('MAC no válida. Usa 12 dígitos hexadecimales, con o sin separadores.');
    $texto=preg_replace('/\s+/u','',$valor);
    if ($texto===null) throw new InvalidArgumentException('MAC no válida. Revisa los caracteres introducidos.');
    if ($texto==='') return null;
    $texto=strtoupper($texto);
    if (!preg_match('/\A(?:[0-9A-F]{12}|[0-9A-F]{2}(?:[:-][0-9A-F]{2}){5}|[0-9A-F]{4}(?:\.[0-9A-F]{4}){2})\z/D',$texto)) {
        throw new InvalidArgumentException('MAC no válida: debe contener 12 dígitos hexadecimales (0–9 y A–F). Ejemplo: AA:BB:CC:DD:EE:FF.');
    }
    return implode(':',str_split(str_replace([':', '-', '.'],'',$texto),2));
}
function scriptFormularioMac(): void
{
    echo '<script src="assets/js/mac_ui.js?v='.(int)filemtime(__DIR__.'/../assets/js/mac_ui.js').'" defer></script>';
}
