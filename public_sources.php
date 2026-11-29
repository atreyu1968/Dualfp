<?php
declare(strict_types=1);
if(!defined('FPDUAL_ENTRY')){http_response_code(404);exit;}
function ps_store(string $dir):?PDO{
 if(!class_exists('PDO')||!in_array('sqlite',PDO::getAvailableDrivers(),true)||!is_file($dir.'/borme.sqlite'))return null;
 $db=new PDO('sqlite:'.$dir.'/borme.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $db->exec('PRAGMA query_only=ON');$db->exec('PRAGMA busy_timeout=2000');return $db;
}
function ps_candidate(array $r):?array{
 $ref=$r['referencia']??'';$source=$r['fuente']??'';
 if(!is_string($ref)||!preg_match('/^(BORME-A-\d{4}-\d+-38):\d{4,8}$/D',$ref,$m)||!is_string($source))return null;
 if($source!=='https://www.boe.es/diario_borme/txt.php?id='.$m[1]&&!preg_match('~^https://www\.boe\.es/borme/dias/\d{4}/\d{2}/\d{2}/pdfs/'.preg_quote($m[1],'~').'\.pdf$~D',$source))return null;
 foreach(['denominacion','municipio','domicilio_social'] as $k)if(!is_string($r[$k]??null)||trim($r[$k])===''||strlen($r[$k])>1000)return null;
 $towns=['arona'=>'Arona','adeje'=>'Adeje','guia de isora'=>'Guía de Isora','santiago del teide'=>'Santiago del Teide'];$town=$towns[location_norm($r['municipio'])]??null;if(!$town)return null;
 return ['ref'=>$ref,'name'=>$r['denominacion'],'town'=>$town,'address'=>$r['domicilio_social'],'source'=>$source];
}
function ps_action(array &$d,string $dir):string{
 require_admin();editable($d,$d['settings']['active']);if(field('confirm')!=='yes')fail('Confirme la decisión.');
 $ref=field('reference',100);$state=field('decision');if(!in_array($state,['reviewed','discarded','pending'],true))fail('Decisión no válida');
 $db=ps_store($dir);if(!$db)fail('Repositorio BORME no disponible',409);
 $q=$db->prepare('SELECT payload FROM candidates WHERE reference=?');$q->execute([$ref]);$raw=$q->fetchColumn();$r=$raw?ps_candidate(json_decode($raw,true)??[]):null;if(!$r||$r['ref']!==$ref)fail('Candidato no válido',404);
 $d['public_source_reviews'][$ref]=['state'=>$state,'at'=>date(DATE_ATOM),'source'=>$r['source'],'name'=>$r['name']];
 audit($d,'Revisión fuente pública: '.$state,$d['settings']['active']);flash('Decisión guardada. No se ha modificado el directorio.');return '?v=public_sources';
}
function ps_ui(array $d,string $dir):void{
 require_admin();echo '<div class="workspace"><section class="card"><h1>Prospección mediante fuentes públicas</h1><p>BORME · Domicilios sociales publicados, no centros de trabajo confirmados. Sin consumo de OpenAI.</p>';
 try{$db=ps_store($dir);if(!$db){echo '<p>Repositorio pendiente de preparación. Se necesita el archivo privado borme.sqlite y la extensión PDO SQLite.</p></section></div>';return;}
 $count=(int)$db->query('SELECT COUNT(*) FROM candidates')->fetchColumn();$days=(int)$db->query('SELECT COUNT(*) FROM days')->fetchColumn();$page=max(1,min(100000,(int)($_GET['page']??1)));$q=$db->prepare('SELECT payload FROM candidates ORDER BY day DESC,reference DESC LIMIT 50 OFFSET ?');$q->bindValue(1,($page-1)*50,PDO::PARAM_INT);$q->execute();
 echo '<p>'.h($days).' días procesados · '.h($count).' anuncios candidatos. Página '.h($page).'.</p><p>Los candidatos revisados o descartados conservan su estado. Esta pantalla no importa fichas.</p>';
 $index=imp_index($d['companies']);echo '<div class="scroll"><table><thead><tr><th>Empresa</th><th>Domicilio social</th><th>Fuente</th><th>Coincidencias</th><th>Revisión</th></tr></thead><tbody>';
 while($raw=$q->fetchColumn()){$r=ps_candidate(json_decode($raw,true)??[]);if(!$r)continue;$ref=$r['ref'];$matches=imp_matches($index,['name'=>$r['name'],'zone'=>$r['town'],'municipality'=>$r['town']]);$state=$d['public_source_reviews'][$ref]['state']??'pending';echo '<tr><td>'.h($r['name']).'</td><td>'.h($r['address'].' · '.$r['town']).'</td><td><a href="'.h($r['source']).'" target="_blank" rel="noopener noreferrer">'.h($ref).'</a></td><td>'.h(count($matches)).' posibles coincidencias</td><td>'.h(['pending'=>'Pendiente','reviewed'=>'Revisada','discarded'=>'Descartada'][$state]??'Pendiente');if(empty($d['courses'][$d['settings']['active']]['closed'])){form_start('ps_review',['reference'=>$ref]);select_field('decision','Decisión',['pending'=>'Pendiente','reviewed'=>'Revisada','discarded'=>'Descartada'],$state);echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmar</label>';end_form('Guardar');}echo '</td></tr>';}
 echo '</tbody></table></div><div class="actions">';if($page>1)echo '<a href="?v=public_sources&amp;page='.($page-1).'">Anterior</a> ';if($page*50<$count)echo '<a href="?v=public_sources&amp;page='.($page+1).'">Siguiente</a>';echo '</div>';
 }catch(Throwable $e){echo '<p class="notice">No se pudo consultar el repositorio BORME. Compruebe su esquema y permisos.</p>';}echo '</section></div>';
}
