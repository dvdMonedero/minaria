<?php
require __DIR__.'/includes/inicializar.php';
$in=input(); $action=$_GET['action'] ?? ($in['action'] ?? '');
function legacyPasswordCheck(string $input,string $stored): bool { if(password_verify($input,$stored)) return true; return hash_equals($stored,hash('sha256',$input)); }
function getMinariaState(int $uid): array {
 global $db;
 $q=$db->prepare('SELECT * FROM aa_usuario WHERE idusuario=?');$q->execute([$uid]);$u=$q->fetch(); if(!$u) throw new Exception('Usuario inexistente.');
 $now=time();$last=(int)($u['fecha_actualizado']?:$now);$elapsed=max(0,$now-$last)/3600;
 $q=$db->prepare("SELECT r.idregion,r.nombre,t.*,a.* FROM aa_usuario_region ur JOIN aa_region r ON r.idregion=ur.idregion JOIN aa_tipo_region t ON t.idtipo_region=r.idtipo_region LEFT JOIN aa_adjetivos_region a ON a.id=r.adjetivo_id WHERE ur.idusuario=?");$q->execute([$uid]);$regions=$q->fetchAll();
 $keys=['piedra','metal','madera','comida','oro','mana'];$prod=array_fill_keys($keys,0.0);
 foreach($regions as $r) foreach($keys as $k){$base=(float)($r['produccion_'.$k.'_hora']??0);$mult=(float)($r['mult_'.$k]??1);$prod[$k]+=$base*$mult;}
 $values=[];$sets=[];$params=[];foreach($keys as $k){$values[$k]=(float)$u[$k]+$prod[$k]*$elapsed;$sets[]="$k=?";$params[]=$values[$k];$sets[]="produccion_{$k}_hora=?";$params[]=$prod[$k];}
 $sets[]='fecha_actualizado=?';$params[]=$now;$params[]=$uid;$db->prepare('UPDATE aa_usuario SET '.implode(',',$sets).' WHERE idusuario=?')->execute($params);
 return ['resources'=>$values,'production'=>$prod,'regions'=>$regions];
}
function fairAdj(): array {
 global $db;
 $rows=$db->query('SELECT * FROM aa_adjetivos_region')->fetchAll();$groups=[];
 foreach($rows as $r){$key=$r['grupo']===null?'row:'.$r['id']:'group:'.$r['grupo'];$groups[$key][]=$r;}
 if(!$groups)throw new Exception('No hay adjetivos configurados.');$g=array_values($groups)[random_int(0,count($groups)-1)];return $g[random_int(0,count($g)-1)];
}
function createRegion(int $uid): array {
 global $db;
 $types=$db->query('SELECT * FROM aa_tipo_region')->fetchAll();if(!$types)throw new Exception('No hay tipos de región.');$t=$types[random_int(0,count($types)-1)];$adj=fairAdj();
 $q=$db->prepare("SELECT * FROM aa_adjetivos_region WHERE (grupo=? OR (grupo IS NULL AND id=?)) AND (genero=? OR genero='todos') AND (numero=? OR numero='todos')");$q->execute([$adj['grupo'],$adj['grupo']===null?$adj['id']:-1,$t['genero'],$t['numero']]);$forms=$q->fetchAll();$a=$forms? $forms[random_int(0,count($forms)-1)]:$adj;
 $phrase=$a['nombre'];$name=(preg_match('/^(de |del )/',$phrase))?$t['nombre'].' '.$phrase:$phrase.' '.$t['nombre'];
 $q=$db->prepare('INSERT INTO aa_region (idtipo_region,nombre,adjetivo_id) VALUES (?,?,?)');$q->execute([$t['idtipo_region'],$name,$a['id']]);$id=(int)$db->lastInsertId();$db->prepare('INSERT INTO aa_usuario_region (idusuario,idregion) VALUES (?,?)')->execute([$uid,$id]);return ['idregion'=>$id,'nombre'=>$name,'tipo'=>$t['nombre']];
}
function ownedRegion(int $uid,int $id): array { global $db;$q=$db->prepare('SELECT r.*,t.nombre tipo,t.genero,t.numero FROM aa_usuario_region ur JOIN aa_region r ON r.idregion=ur.idregion JOIN aa_tipo_region t ON t.idtipo_region=r.idtipo_region WHERE ur.idusuario=? AND r.idregion=?');$q->execute([$uid,$id]);$r=$q->fetch();if(!$r)throw new Exception('Región no encontrada o no pertenece a tu reino.');return $r; }
try {
 switch($action){
  case 'signup':
   $email=strtolower(trim($in['email']??''));$password=(string)($in['password']??'');if(!filter_var($email,FILTER_VALIDATE_EMAIL))jsonOut(['error'=>'Correo no válido.'],400);if(strlen($password)<8)jsonOut(['error'=>'La contraseña debe tener al menos 8 caracteres.'],400);
   $local=substr(explode('@',$email)[0],0,100);$username=$local;$q=$db->prepare('SELECT idusuario FROM aa_usuario WHERE nombre=?');$q->execute([$username]);if($q->fetch())$username=$local.'_'.substr(bin2hex(random_bytes(3)),0,6);
   $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$q=$db->prepare('INSERT INTO aa_usuario (nombre,email,password,confirmado,piedra,madera,fecha_actualizado,verification_token_hash,verification_expires_at) VALUES (?,?,?,0,100,100,?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR))');$q->execute([$username,$email,password_hash($password,PASSWORD_DEFAULT),time(),$hash]);$uid=(int)$db->lastInsertId();createRegion($uid);$_SESSION['user']=['id'=>$uid,'name'=>$username,'email'=>$email,'verified'=>false];$sent=mailVerification($email,$token);jsonOut(['message'=>$sent?'Cuenta creada. Revisa tu correo y confirma para continuar.':'Cuenta creada, pero el servidor no pudo enviar el correo. Configura mail() y usa VERIFY.','verified'=>false]);
  case 'login':
   $identity=strtolower(trim($in['identity']??''));$password=(string)($in['password']??'');$q=$db->prepare('SELECT * FROM aa_usuario WHERE LOWER(email)=? OR LOWER(nombre)=? LIMIT 1');$q->execute([$identity,$identity]);$u=$q->fetch();if(!$u||!legacyPasswordCheck($password,$u['password']))jsonOut(['error'=>'Usuario/correo o contraseña incorrectos.'],401);$verified=(bool)$u['confirmado'];$_SESSION['user']=['id'=>(int)$u['idusuario'],'name'=>$u['nombre'],'email'=>$u['email'],'verified'=>$verified];jsonOut(['message'=>$verified?'Sesión iniciada.':'Cuenta pendiente de verificación.','verified'=>$verified]);
  case 'verify':
   $token=(string)($in['token']??'');$hash=hash('sha256',$token);$q=$db->prepare('UPDATE aa_usuario SET confirmado=1,verification_token_hash=NULL,verification_expires_at=NULL WHERE verification_token_hash=? AND verification_expires_at>NOW()');$q->execute([$hash]);if(!$q->rowCount())jsonOut(['error'=>'Enlace inválido o caducado.'],400);if(isset($_SESSION['user'])){$_SESSION['user']['verified']=true;}jsonOut(['message'=>'Correo confirmado. Ya puedes usar DOS Web.']);
  case 'resend':
   $u=requireUser();if($u['verified'])jsonOut(['message'=>'Correo ya confirmado.']);$token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$db->prepare('UPDATE aa_usuario SET verification_token_hash=?,verification_expires_at=DATE_ADD(NOW(),INTERVAL 24 HOUR) WHERE idusuario=?')->execute([$hash,$u['id']]);$sent=mailVerification($u['email'],$token);jsonOut(['message'=>$sent?'Correo de confirmación enviado.':'No se pudo enviar el correo.']);
  case 'reset':
   $u=verifiedUser();
   $now=time();
   $q=$db->prepare('UPDATE aa_usuario SET piedra=0,metal=0,madera=0,comida=0,oro=0,mana=0,fecha_actualizado=? WHERE idusuario=?');
   $q->execute([$now,$u['id']]);
   jsonOut(['message'=>'RESET completado. Todos tus recursos están a cero. La producción de tus regiones se mantiene.']);
  case 'logout': session_destroy();jsonOut(['message'=>'Sesión cerrada.']);
  case 'me': $u=requireUser();jsonOut(['user'=>$u]);
  case 'init': $u=verifiedUser();$state=getMinariaState($u['id']);$q=$db->prepare('SELECT r.idregion,r.nombre,r.idtipo_region,t.nombre tipo FROM aa_usuario_region ur JOIN aa_region r ON r.idregion=ur.idregion JOIN aa_tipo_region t ON t.idtipo_region=r.idtipo_region WHERE ur.idusuario=?');$q->execute([$u['id']]);jsonOut(['regions'=>$q->fetchAll(),'resources'=>$state['resources'],'production'=>$state['production']]);
  case 'region': $u=verifiedUser();$id=(int)($in['id']??0);$r=ownedRegion($u['id'],$id);getMinariaState($u['id']);$q=$db->prepare('SELECT e.*,COALESCE(re.nivel,0) nivel FROM aa_edificio e LEFT JOIN aa_region_edificio re ON re.idregion=? AND re.idedificio=e.idedificio ORDER BY e.nombre');$q->execute([$id]);jsonOut(['region'=>$r,'buildings'=>$q->fetchAll()]);
  case 'explore':
   $u=verifiedUser();$uid=$u['id'];$q=$db->prepare("SELECT * FROM aa_exploracion WHERE idusuario=? AND estado='activa' ORDER BY fecha_inicio DESC LIMIT 1");$q->execute([$uid]);$active=$q->fetch();if($active){$start=strtotime($active['fecha_inicio']);$end=strtotime($active['fecha_fin']);$now=time();$pct=min(100,max(0,(int)floor(($now-$start)/max(1,$end-$start)*100)));if($now>=$end){$region=createRegion($uid);$db->prepare("UPDATE aa_exploracion SET estado='finalizada',idregion_nueva=? WHERE idexploracion=?")->execute([$region['idregion'],$active['idexploracion']]);jsonOut(['state'=>'finished','progress'=>100,'message'=>'Exploración completada. Nueva región: '.$region['nombre']]);}jsonOut(['state'=>'active','progress'=>$pct,'remainingSeconds'=>$end-$now,'message'=>'Exploración en curso: '.$pct.'%']);}
   $mins=(int)($config['exploration_minutes']??30);$start=date('Y-m-d H:i:s');$end=date('Y-m-d H:i:s',time()+$mins*60);$db->prepare("INSERT INTO aa_exploracion (idusuario,fecha_inicio,fecha_fin,estado) VALUES (?,?,?,'activa')")->execute([$uid,$start,$end]);jsonOut(['state'=>'active','progress'=>0,'remainingSeconds'=>$mins*60,'message'=>'Exploración iniciada. Duración: '.$mins.' minutos.']);
  case 'buildings':
   $u=verifiedUser();$rid=(int)($in['regionId']??0);ownedRegion($u['id'],$rid);getMinariaState($u['id']);$q=$db->prepare('SELECT e.*,COALESCE(re.nivel,0) nivel FROM aa_edificio e LEFT JOIN aa_region_edificio re ON re.idregion=? AND re.idedificio=e.idedificio ORDER BY e.nombre');$q->execute([$rid]);$buildings=$q->fetchAll();$reqs=$db->query('SELECT * FROM aa_edificiorequiere')->fetchAll();$userQ=$db->prepare('SELECT piedra,metal,madera,comida,oro,mana FROM aa_usuario WHERE idusuario=?');$userQ->execute([$u['id']]);$resources=$userQ->fetch();$costFields=['piedra'=>'piedra','metal'=>'metal','madera'=>'madera','comida'=>'comida','oro'=>'oro','mana'=>'magia'];$out=[];foreach($buildings as $b){$lv=(int)$b['nivel'];$mult=(float)$b['multiplicador_coste'];$cost=[];foreach($costFields as $res=>$col)$cost[$res]=(float)$b['coste_'.$col]*pow($mult,$lv);$pr=[];foreach($reqs as $rq)if((int)$rq['idedificio']===(int)$b['idedificio']){$reqB=null;foreach($buildings as $candidate)if((int)$candidate['idedificio']===(int)$rq['idedificio_requerido'])$reqB=$candidate;$cur=(int)($reqB['nivel']??0);$pr[]=['name'=>$reqB['nombre']??('#'.$rq['idedificio_requerido']),'required'=>(int)$rq['nivel_edificio_requerido'],'current'=>$cur,'ok'=>$cur>=(int)$rq['nivel_edificio_requerido']];}$available=true;foreach($pr as $p)if(!$p['ok'])$available=false;foreach($cost as $res=>$amount)if((float)$resources[$res]<$amount)$available=false;$b['nextLevel']=$lv+1;$b['cost']=$cost;$b['prerequisites']=$pr;$b['available']=$available;$out[]=$b;}jsonOut(['buildings'=>$out,'resources'=>$resources]);
  case 'build':
   $u=verifiedUser();$rid=(int)($in['regionId']??0);$bid=(int)($in['buildingId']??0);ownedRegion($u['id'],$rid);getMinariaState($u['id']);$q=$db->prepare('SELECT * FROM aa_edificio WHERE idedificio=?');$q->execute([$bid]);$b=$q->fetch();if(!$b)jsonOut(['error'=>'Edificio inexistente.'],404);$q=$db->prepare('SELECT nivel FROM aa_region_edificio WHERE idregion=? AND idedificio=?');$q->execute([$rid,$bid]);$level=(int)($q->fetchColumn()?:0);$mult=(float)$b['multiplicador_coste'];$cost=['piedra'=>(float)$b['coste_piedra']*pow($mult,$level),'metal'=>(float)$b['coste_metal']*pow($mult,$level),'madera'=>(float)$b['coste_madera']*pow($mult,$level),'comida'=>(float)$b['coste_comida']*pow($mult,$level),'oro'=>(float)$b['coste_oro']*pow($mult,$level),'mana'=>(float)$b['coste_magia']*pow($mult,$level)];$q=$db->prepare('SELECT * FROM aa_edificiorequiere WHERE idedificio=?');$q->execute([$bid]);foreach($q->fetchAll() as $req){$q2=$db->prepare('SELECT nivel FROM aa_region_edificio WHERE idregion=? AND idedificio=?');$q2->execute([$rid,$req['idedificio_requerido']]);if((int)($q2->fetchColumn()?:0)<(int)$req['nivel_edificio_requerido']) jsonOut(['error'=>'No cumples los requisitos de construcción.'],400);}
   $q=$db->prepare('SELECT piedra,metal,madera,comida,oro,mana FROM aa_usuario WHERE idusuario=?');$q->execute([$u['id']]);$res=$q->fetch();foreach($cost as $k=>$v)if((float)$res[$k]<$v)jsonOut(['error'=>'Recursos insuficientes: '.$k.'.'],400);$db->prepare('UPDATE aa_usuario SET piedra=piedra-?,metal=metal-?,madera=madera-?,comida=comida-?,oro=oro-?,mana=mana-? WHERE idusuario=?')->execute([$cost['piedra'],$cost['metal'],$cost['madera'],$cost['comida'],$cost['oro'],$cost['mana'],$u['id']]);$db->prepare('INSERT INTO aa_region_edificio (idregion,idedificio,nivel) VALUES (?,?,1) ON DUPLICATE KEY UPDATE nivel=nivel+1')->execute([$rid,$bid]);jsonOut(['message'=>'Construcción completada: '.$b['nombre'].' nivel '.($level+1).'.']);
  default: jsonOut(['error'=>'Acción desconocida.'],400);
 }
} catch(Throwable $e){jsonOut(['error'=>$e->getMessage()],500);}
