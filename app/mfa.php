<?php
declare(strict_types=1);

/** MFA primitives. The encryption key is provisioned outside the web root. */
function mfa_key(): string {
    $path='/etc/clinivexa/mfa_encryption.key';
    $raw=@file_get_contents($path);
    if(!is_string($raw)) throw new RuntimeException('MFA encryption key is unavailable.');
    $raw=trim($raw);
    if(!preg_match('/\A[a-f0-9]{64}\z/i',$raw)) throw new RuntimeException('MFA encryption key has an invalid format.');
    return hex2bin($raw);
}
function mfa_encrypt(string $plain): string {
    $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',mfa_key(),OPENSSL_RAW_DATA,$iv,$tag,'clinivexa-mfa-v1',16);
    if(!is_string($cipher)) throw new RuntimeException('MFA secret encryption failed.');
    return 'v1:'.base64_encode($iv.$tag.$cipher);
}
function mfa_decrypt(?string $value): ?string {
    if(!$value||!str_starts_with($value,'v1:'))return null;
    $raw=base64_decode(substr($value,3),true);if(!is_string($raw)||strlen($raw)<29)return null;
    $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',mfa_key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'clinivexa-mfa-v1');
    return is_string($plain)?$plain:null;
}
function mfa_base32_encode(string $data): string {
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';foreach(str_split($data) as $c)$bits.=str_pad(decbin(ord($c)),8,'0',STR_PAD_LEFT);
    $out='';foreach(str_split($bits,5) as $chunk)$out.=$alphabet[bindec(str_pad($chunk,5,'0'))];return $out;
}
function mfa_base32_decode(string $text): string {
    $text=strtoupper(rtrim(str_replace([' ','-'],'',$text),'='));$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';
    foreach(str_split($text) as $c){$n=strpos($alphabet,$c);if($n===false)throw new InvalidArgumentException('Invalid authenticator secret.');$bits.=str_pad(decbin($n),5,'0',STR_PAD_LEFT);}
    $out='';foreach(str_split($bits,8) as $chunk)if(strlen($chunk)===8)$out.=chr(bindec($chunk));return $out;
}
function mfa_totp(string $secret,?int $timestamp=null): string {
    $counter=intdiv($timestamp??time(),30);$key=mfa_base32_decode($secret);$msg=pack('N2',($counter>>32)&0xffffffff,$counter&0xffffffff);
    $hash=hash_hmac('sha1',$msg,$key,true);$offset=ord($hash[19])&15;$value=((ord($hash[$offset])&127)<<24)|((ord($hash[$offset+1])&255)<<16)|((ord($hash[$offset+2])&255)<<8)|(ord($hash[$offset+3])&255);
    return str_pad((string)($value%1000000),6,'0',STR_PAD_LEFT);
}
function mfa_verify_totp(string $secret,string $code): bool {
    $code=preg_replace('/\D/','',$code)??'';if(strlen($code)!==6)return false;
    for($i=-1;$i<=1;$i++)if(hash_equals(mfa_totp($secret,time()+$i*30),$code))return true;return false;
}
function mfa_user_row(PDO $pdo,int $userId): ?array {
    $q=$pdo->prepare('SELECT * FROM user_mfa WHERE user_id=?');$q->execute([$userId]);$r=$q->fetch();return $r?:null;
}
function mfa_generate_recovery_codes(): array { $codes=[];for($i=0;$i<10;$i++){$raw=strtoupper(bin2hex(random_bytes(16)));$codes[]=implode('-',str_split($raw,8));}return $codes; }
function mfa_recovery_hashes(array $codes): string { return json_encode(array_map(fn($c)=>password_hash(mfa_normalize_recovery($c),PASSWORD_DEFAULT),$codes),JSON_THROW_ON_ERROR); }
function mfa_normalize_recovery(string $code): string { return strtoupper(preg_replace('/[^a-f0-9]/i','',$code)??''); }
function mfa_complete_recovery(PDO $pdo,int $userId,string $input): bool {
    $input=mfa_normalize_recovery($input);if(strlen($input)!==32)return false;
    $pdo->beginTransaction();try{$q=$pdo->prepare('SELECT recovery_hashes_json FROM user_mfa WHERE user_id=? FOR UPDATE');$q->execute([$userId]);$json=$q->fetchColumn();$hashes=json_decode((string)$json,true);
      if(!is_array($hashes)){$pdo->commit();return false;}$found=null;foreach($hashes as $i=>$hash)if(is_string($hash)&&password_verify($input,$hash)){$found=$i;break;}
      if($found===null){$pdo->commit();return false;}unset($hashes[$found]);$u=$pdo->prepare('UPDATE user_mfa SET recovery_hashes_json=?,failed_attempts=0,locked_until=NULL,updated_at=? WHERE user_id=?');$u->execute([json_encode(array_values($hashes),JSON_THROW_ON_ERROR),date('Y-m-d H:i:s'),$userId]);$pdo->commit();return true;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
