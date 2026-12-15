<?php
/** Presentación compartida: no modifica los valores ni las reglas de guardado. */
function iniciarPresentacionActivo(string $tipo,string $modo,array $errores=[]): void
{
    $datos=htmlspecialchars(json_encode((object)$errores,JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    echo '<link rel="stylesheet" href="assets/sap_selector.css?v='.(int)filemtime(__DIR__.'/../assets/sap_selector.css').'">';
    echo '<link rel="stylesheet" href="assets/activos_ui.css?v='.(int)filemtime(__DIR__.'/../assets/activos_ui.css').'">';
    echo '<div class="asset-workspace" data-asset-kind="'.htmlspecialchars($tipo).'" data-asset-mode="'.htmlspecialchars($modo).'" data-asset-errors="'.$datos.'">';
}
function cerrarPresentacionActivo(): void
{
    echo '</div><script src="assets/js/activos_ui.js?v='.(int)filemtime(__DIR__.'/../assets/js/activos_ui.js').'" defer></script>';
    echo '<script src="assets/js/sap_selector.js?v='.(int)filemtime(__DIR__.'/../assets/js/sap_selector.js').'" defer></script>';
}
function secretoActivo(string $nombre,?string $valor): string
{
    if ($valor===null||$valor==='') return '<span class="text-muted">Sin registrar</span>';
    $id='secreto-'.preg_replace('/[^a-z0-9_-]/i','',$nombre);
    return '<span class="asset-secret"><input id="'.$id.'" class="form-control asset-secret-value" type="password" value="'.htmlspecialchars($valor,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'" readonly autocomplete="off" aria-label="'.htmlspecialchars($nombre).'" data-asset-secret><button type="button" class="btn btn-sm btn-outline-secondary" data-secret-target="'.$id.'" aria-controls="'.$id.'" aria-expanded="false">Mostrar '.htmlspecialchars($nombre).'</button></span>';
}
