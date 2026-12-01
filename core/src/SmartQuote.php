<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
use JsonException;
final class SmartQuote {
 private Auth $auth;
 public function __construct(private PDO $p){$this->auth=new Auth($p);}
 private function q(string $sql,array $args=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($args);return $q;}
 private function lock(string $key):void{$this->q("SELECT pg_advisory_xact_lock(hashtextextended(?,0))",[$key]);}
 private function audit(array $actor,string $action,?int $id,string $outcome='success'):void{$this->auth->audit((int)$actor['id'],$action,'smart_quote',$id,$outcome);}
 private function policy(int $owner):?array{
  $r=$this->q('SELECT version,config,created_at FROM core.profit_policies WHERE owner_id=? ORDER BY version DESC LIMIT 1',[$owner])->fetch();
  return $r?['version'=>(int)$r['version'],'config'=>ProfitIntelligence::policy(json_decode($r['config'],false,16,JSON_THROW_ON_ERROR)),'created_at'=>$r['created_at']]:null;
 }
 private function savePolicy(array $a,array $actor):array{
  ProfitIntelligence::exact($a,['expected_version','config']);$expected=ProfitIntelligence::integer($a['expected_version'],0,1000000);$p=ProfitIntelligence::policy($a['config']);$owner=(int)$actor['id'];
  return Database::transaction($this->p,function()use($owner,$p,$expected,$actor){
   $this->lock('profit-policy:'.$owner);$old=$this->policy($owner);
   if(($old['version']??0)!==$expected||$expected===1000000)return [409,['error'=>'Policy version conflict']];
   $v=$expected+1;$this->q('INSERT INTO core.profit_policies(owner_id,version,config) VALUES (?,?,CAST(? AS jsonb))',[$owner,$v,json_encode($p,JSON_THROW_ON_ERROR)]);
   $this->audit($actor,'profit_policy',null);return [201,['version'=>$v,'config'=>$p]];
  });
 }
 private function quote(array $a,array $actor,bool $save):array{
  $key=null;if($save){$key=$a['request_key']??null;unset($a['request_key']);if(!is_string($key)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$key))throw new InvalidArgumentException();}
  $in=ProfitIntelligence::inputs($a);$owner=(int)$actor['id'];
  return Database::transaction($this->p,function()use($in,$owner,$actor,$save,$key){
   $this->lock('profit-policy:'.$owner);$this->lock('home-dna:'.$in['property_id']);
   $home=$this->q('SELECT r.revision,r.profile FROM core.home_properties p CROSS JOIN LATERAL (SELECT revision,profile FROM core.home_revisions WHERE property_id=p.id ORDER BY revision DESC LIMIT 1) r WHERE p.id=? AND p.owner_id=?',[$in['property_id'],$owner])->fetch();
   if(!$home){$this->audit($actor,'quote_authorize',null,'denied');return [404,['error'=>'Not found']];}
   $policy=$this->policy($owner);
   if(!$policy||$policy['version']!==$in['policy_version']||(int)$home['revision']!==$in['property_revision'])return [409,['error'=>'Reload current property and policy']];
   $raw=file_get_contents(__DIR__.'/../estimator-config.json');if($raw===false)throw new \RuntimeException('Missing base config');
   $base=$this->q("SELECT id FROM core.pricing_versions WHERE version=1 AND status='published' AND checksum=? AND config_json=CAST(? AS jsonb)",[hash('sha256',$raw),$raw])->fetchColumn();
   if($base===false)return [409,['error'=>'Canonical base pricing not published']];
   $profile=HomeDNA::profile(json_decode($home['profile'],false,16,JSON_THROW_ON_ERROR));
   $result=ProfitIntelligence::calculate($policy['config'],$in,$profile);
   $out=['property_id'=>$in['property_id'],'property_revision'=>$in['property_revision'],'policy_version'=>$in['policy_version'],'base_pricing_id'=>(int)$base,'inputs'=>$in,'result'=>$result];
   if(!$save)return [200,$out];
   $id=(int)$this->q('INSERT INTO core.smart_quotes(owner_id,property_id,property_revision,policy_version,base_pricing_id,request_key,inputs,result,decision) VALUES (?,?,?,?,?,CAST(? AS uuid),CAST(? AS jsonb),CAST(? AS jsonb),?) RETURNING id',
    [$owner,$in['property_id'],$in['property_revision'],$in['policy_version'],(int)$base,$key,json_encode($in,JSON_THROW_ON_ERROR),json_encode($result,JSON_THROW_ON_ERROR),$result['decision']])->fetchColumn();
   $this->audit($actor,'quote_snapshot',$id);return [201,['id'=>$id]+$out];
  });
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  try{
   if(getenv('CORE_LAB')!=='1')return [503,['error'=>'Private lab only']];
   if(!preg_match('~^/v1/admin/smart-quote/(policy|save-policy|calculate|save|get|list)$~D',$path,$m))return [404,['error'=>'Not found']];
   if($method!=='POST')return [405,['error'=>'Method not allowed']];
   if(strtolower(trim(explode(';',$type)[0]))!=='application/json')return [415,['error'=>'JSON required']];
   if($query)throw new InvalidArgumentException();
   $actor=$this->auth->actor($authorization);
   if(!$actor){$this->auth->audit(null,'authenticate','smart_quote',null,'denied');return [401,['error'=>'Authentication required']];}
   if($actor['role']!=='owner'){$this->audit($actor,'quote_authorize',null,'denied');return [403,['error'=>'Forbidden']];}
   $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException();$a=(array)$obj;$owner=(int)$actor['id'];$action=$m[1];
   if($action==='policy'){ProfitIntelligence::exact($a,[]);return [200,['policy'=>$this->policy($owner)]];}
   if($action==='save-policy')return $this->savePolicy($a,$actor);
   if($action==='calculate'||$action==='save')return $this->quote($a,$actor,$action==='save');
   if($action==='get'){
    ProfitIntelligence::exact($a,['id']);$id=ProfitIntelligence::id($a['id']);$r=$this->q('SELECT id,property_id,property_revision,policy_version,base_pricing_id,inputs,result,decision,created_at FROM core.smart_quotes WHERE id=? AND owner_id=?',[$id,$owner])->fetch();
    if(!$r){$this->audit($actor,'quote_authorize',null,'denied');return [404,['error'=>'Not found']];}
    foreach(['id','property_id','property_revision','policy_version','base_pricing_id'] as $k)$r[$k]=(int)$r[$k];foreach(['inputs','result'] as $k)$r[$k]=json_decode($r[$k],true,16,JSON_THROW_ON_ERROR);
    return [200,$r];
   }
   ProfitIntelligence::exact($a,['property_id','after_id','limit']);$pid=ProfitIntelligence::id($a['property_id']);$after=ProfitIntelligence::integer($a['after_id'],0,9007199254740991);$limit=ProfitIntelligence::integer($a['limit'],1,25);
   if(!$this->q('SELECT id FROM core.home_properties WHERE id=? AND owner_id=?',[$pid,$owner])->fetchColumn())return [404,['error'=>'Not found']];
   $rows=$this->q("SELECT id,property_id,property_revision,policy_version,decision,created_at,result->>'proposed_price_cents' AS proposed_price_cents FROM core.smart_quotes WHERE owner_id=? AND property_id=? AND id>? ORDER BY id LIMIT ".($limit+1),[$owner,$pid,$after])->fetchAll();
   $more=count($rows)>$limit;if($more)array_pop($rows);foreach($rows as &$r)foreach(['id','property_id','property_revision','policy_version','proposed_price_cents'] as $k)$r[$k]=(int)$r[$k];unset($r);
   return [200,['items'=>$rows,'next_after_id'=>$more?$rows[count($rows)-1]['id']:null]];
  }catch(InvalidArgumentException|JsonException){return [400,['error'=>'Invalid request']];}
  catch(\PDOException $e){return match($e->getCode()){'23505'=>[409,['error'=>'Conflict']],'55P03','57014','40001','40P01'=>[503,['error'=>'Temporarily unavailable']],default=>[500,['error'=>'Internal error']]};}
  catch(\Throwable){return [500,['error'=>'Internal error']];}
 }
}
