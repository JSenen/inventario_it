<?php
/** QR Model 2, versión 6, nivel L, modo byte y máscara 0. Sin servicios externos. */
function qrMultiplicar(int $a, int $b): int
{
    $r=0;
    while($b){if($b&1)$r^=$a;$a<<=1;if($a&256)$a^=0x11d;$b>>=1;}
    return $r;
}
function qrResto(array $datos, int $grado): array
{
    $generador=[1];$raiz=1;
    for($i=0;$i<$grado;$i++){
        $nuevo=array_fill(0,count($generador)+1,0);
        foreach($generador as $j=>$v){$nuevo[$j]^=$v;$nuevo[$j+1]^=qrMultiplicar($v,$raiz);}
        $generador=$nuevo;$raiz=qrMultiplicar($raiz,2);
    }
    $resto=array_fill(0,$grado,0);
    foreach($datos as $v){$factor=$v^array_shift($resto);$resto[]=0;for($j=0;$j<$grado;$j++)$resto[$j]^=qrMultiplicar($generador[$j+1],$factor);}
    return $resto;
}
function qrEtiquetaMatriz(string $texto): array
{
    if($texto===''||strlen($texto)>134)throw new InvalidArgumentException('La dirección de la ficha es demasiado larga para esta etiqueta QR (máximo 134 bytes).');
    $bits='0100'.str_pad(decbin(strlen($texto)),8,'0',STR_PAD_LEFT);
    foreach(unpack('C*',$texto) as $v)$bits.=str_pad(decbin($v),8,'0',STR_PAD_LEFT);
    $bits.=str_repeat('0',min(4,1088-strlen($bits)));$bits.=str_repeat('0',(8-strlen($bits)%8)%8);
    $datos=[];foreach(str_split($bits,8) as $b)$datos[]=bindec($b);
    for($i=0;count($datos)<136;$i++)$datos[]=($i%2===0?0xec:0x11);
    $bloques=[array_slice($datos,0,68),array_slice($datos,68,68)];$ecc=[qrResto($bloques[0],18),qrResto($bloques[1],18)];$bytes=[];
    for($i=0;$i<68;$i++)foreach($bloques as $bloque)$bytes[]=$bloque[$i];
    for($i=0;$i<18;$i++)foreach($ecc as $bloque)$bytes[]=$bloque[$i];
    $flujo='';foreach($bytes as $v)$flujo.=str_pad(decbin($v),8,'0',STR_PAD_LEFT);
    $n=41;$m=array_fill(0,$n,array_fill(0,$n,false));$funcion=$m;
    $poner=static function(int $x,int $y,bool $negro)use(&$m,&$funcion,$n){if($x>=0&&$y>=0&&$x<$n&&$y<$n){$m[$y][$x]=$negro;$funcion[$y][$x]=true;}};
    foreach([[0,0],[$n-7,0],[0,$n-7]] as [$x,$y])for($dy=-1;$dy<=7;$dy++)for($dx=-1;$dx<=7;$dx++)$poner($x+$dx,$y+$dy,$dx>=0&&$dy>=0&&$dx<=6&&$dy<=6&&($dx===0||$dy===0||$dx===6||$dy===6||($dx>=2&&$dx<=4&&$dy>=2&&$dy<=4)));
    for($i=8;$i<$n-8;$i++){$poner(6,$i,$i%2===0);$poner($i,6,$i%2===0);}
    for($dy=-2;$dy<=2;$dy++)for($dx=-2;$dx<=2;$dx++)$poner(34+$dx,34+$dy,max(abs($dx),abs($dy))!==1);
    $formato=8;$resto=$formato;for($i=0;$i<10;$i++)$resto=($resto<<1)^(($resto>>9)*0x537);$formato=(($formato<<10)|$resto)^0x5412;
    $bit=static fn($i)=>(bool)(($formato>>$i)&1);
    for($i=0;$i<=5;$i++)$poner(8,$i,$bit($i));$poner(8,7,$bit(6));$poner(8,8,$bit(7));$poner(7,8,$bit(8));
    for($i=9;$i<15;$i++)$poner(14-$i,8,$bit($i));
    for($i=0;$i<8;$i++)$poner($n-1-$i,8,$bit($i));
    for($i=8;$i<15;$i++)$poner(8,$n-15+$i,$bit($i));$poner(8,$n-8,true);
    $indice=0;$arriba=true;
    for($x=$n-1;$x>=1;$x-=2){if($x===6)$x--;for($v=0;$v<$n;$v++){$y=$arriba?$n-1-$v:$v;for($j=0;$j<2;$j++){$xx=$x-$j;if($funcion[$y][$xx])continue;$negro=($flujo[$indice++]??'0')==='1';$m[$y][$xx]=($negro !== (($xx+$y)%2===0));}}$arriba=!$arriba;}
    return $m;
}
function qrEtiquetaSvg(string $texto): string
{
    $matriz=qrEtiquetaMatriz($texto);$ruta='';
    foreach($matriz as $y=>$fila)foreach($fila as $x=>$negro)if($negro)$ruta.='M'.($x+4).' '.($y+4).'h1v1h-1z';
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 49 49" role="img" aria-label="QR de acceso a la ficha" shape-rendering="crispEdges"><rect width="49" height="49" fill="white"/><path d="'.$ruta.'" fill="black"/></svg>';
}
