<?php
declare(strict_types=1);
if(!defined('FPDUAL_ENTRY')){http_response_code(404);exit;}
function ds_municipalities():array{
 return ['Arona'=>['Arona','Los Cristianos','Las Américas','Las Galletas','Costa del Silencio','Valle San Lorenzo'],
 'Adeje'=>['Adeje','Costa Adeje','Fañabé','Callao Salvaje','Playa Paraíso'],
 'Guía de Isora'=>['Guía de Isora','Playa San Juan','Alcalá','Chío'],
 'Santiago del Teide'=>['Santiago del Teide','Puerto de Santiago','Los Gigantes','Tamaimo']];
}
function ds_sectors():array{
 return ['advisory'=>['asesoría fiscal contable laboral','gestoría administrativa','despacho de economistas'],
 'employment'=>['empresa de trabajo temporal','agencia de colocación'],
 'property'=>['administrador de fincas','inmobiliaria','notaría'],
 'hospitality'=>['hotel','apartahotel','cadena hotelera'],
 'commerce'=>['distribuidor mayorista','empresa de suministros'],
 'logistics'=>['transporte de mercancías','operador logístico'],
 'automotive'=>['taller mecánico','concesionario de vehículos']];
}
function ds_plan(string $municipality,string $sector):array{
 $places=ds_municipalities();$sectors=ds_sectors();
 if(!isset($places[$municipality],$sectors[$sector]))throw new InvalidArgumentException('Ámbito de búsqueda no válido.');
 $out=[];
 foreach($places[$municipality] as $place)foreach($sectors[$sector] as $term){
  $query=$term.' '.$place.' Tenerife';
  $out[]=['id'=>hash('sha256',$municipality.'|'.$sector.'|'.$query),'municipality'=>$municipality,'locality'=>$place,'sector'=>$sector,'query'=>$query];
 }
 return $out;
}
function ds_company_queries(string $name,string $municipality):array{
 $name=trim($name);
 if($name===''||strlen($name)>250||preg_match('/[\x00-\x1f]/',$name)||!isset(ds_municipalities()[$municipality]))throw new InvalidArgumentException('Datos de empresa no válidos.');
 $safe=str_replace(['"','\\'],' ',$name);
 return ['"'.$safe.'" '.$municipality.' Tenerife web oficial','"'.$safe.'" Tenerife contacto'];
}
