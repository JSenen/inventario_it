<?php
/** Resuelve únicamente adjuntos dentro de uploads/adjuntos, también frente a enlaces simbólicos. */
function rutaDescargaAdjunto(string $raizWeb,string $rutaRelativa): ?string
{
    if (str_contains($rutaRelativa,"\0")) return null;
    $base=realpath($raizWeb.'/uploads/adjuntos');
    $archivo=realpath($raizWeb.'/'.ltrim($rutaRelativa,'/'));
    if (!$base||!$archivo||!is_file($archivo)||!str_starts_with($archivo,$base.DIRECTORY_SEPARATOR)) return null;
    return $archivo;
}
function nombreDescargaAdjunto(string $nombre): string
{
    $nombre=basename(str_replace('\\','/',$nombre));
    $nombre=str_replace(["\r","\n","\0"],'',$nombre);
    return $nombre!==''?$nombre:'adjunto';
}
