<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
use JsonException;
use Throwable;
require_once __DIR__.'/Estimate.php';
require_once __DIR__.'/AdminOperations.php';
require_once __DIR__.'/AdminGovernance.php';
require_once __DIR__.'/AdminLogistics.php';
require_once __DIR__.'/LiveTracking.php';
require_once __DIR__.'/ServiceAreas.php';
require_once __DIR__.'/HomeDNA.php';
require_once __DIR__.'/ProfitIntelligence.php';
require_once __DIR__.'/SmartQuote.php';
require_once __DIR__.'/BookingPlanner.php';
require_once __DIR__.'/SmartBooking.php';
require_once __DIR__.'/CustomerPortal.php';
require_once __DIR__.'/ProfessionalPortal.php';
require_once __DIR__.'/QualityIntelligence.php';
require_once __DIR__.'/FinanceIntelligence.php';
require_once __DIR__.'/InventoryIntelligence.php';
require_once __DIR__.'/AcademyIntelligence.php';
require_once __DIR__.'/AutomationIntelligence.php';
require_once __DIR__.'/RentalIntelligence.php';
require_once __DIR__.'/EnterpriseIntelligence.php';
require_once __DIR__.'/SmartAIIntelligence.php';
final class Api {
 private Auth $auth;
 public function __construct(private PDO $p){$this->auth=new Auth($p);}
 private static function text(array $v,string $key,int $max,bool $required=true):string{
  $s=$v[$key]??'';if(!is_string($s)||strlen($s)>$max||str_contains($s,"\0")||($required&&trim($s)===''))throw new InvalidArgumentException('Invalid field');return trim($s);
 }
 private static function object(string $raw,array $allowed):array{
  $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException('Expected JSON object');
  $a=(array)$obj;if(array_diff(array_keys($a),$allowed))throw new InvalidArgumentException('Unexpected field');return $a;
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $contentType,string $raw):array{
  try{
   if(strlen($raw)>16384)return [413,['error'=>'Request too large']];
   if(preg_match('~^/v1/(admin|customer-portal|professional-portal)/smart-ai/~',$path))return (new SmartAIIntelligence($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(preg_match('~^/v1/(admin|professional-portal)/enterprise/~',$path))return (new EnterpriseIntelligence($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/airbnb/'))return (new RentalIntelligence($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/automation/'))return (new AutomationIntelligence($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(preg_match('~^/v1/(admin|professional-portal)/academy/~',$path))return (new AcademyIntelligence($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(preg_match('~^/v1/(admin|professional-portal)/inventory/~',$path))return (new InventoryIntelligence($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/finance/'))return (new FinanceIntelligence($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(preg_match('~^/v1/(admin|customer-portal|professional-portal)/quality/~',$path))return (new QualityIntelligence($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/professional-portal/')||str_starts_with($path,'/v1/admin/professional-portal/'))return (new ProfessionalPortal($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/customer-portal/')||str_starts_with($path,'/v1/admin/customer-portal/'))return (new CustomerPortal($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/tracking/'))return (new LiveTracking($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/service-areas/'))return (new ServiceAreas($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/logistics/'))return (new AdminLogistics($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/governance/'))return (new AdminGovernance($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/home-dna/'))return (new HomeDNA($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/smart-quote/'))return (new SmartQuote($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/smart-booking/'))return (new SmartBooking($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if(str_starts_with($path,'/v1/admin/'))return (new AdminOperations($this->p))->handle($method,$path,$query,$authorization,$contentType,$raw);
   if($path==='/health')return $method==='GET'?[200,['status'=>'ok']]:[405,['error'=>'Method not allowed']];
   $routes=['/v1/auth/login'=>['POST'],'/v1/auth/logout'=>['POST'],'/v1/me'=>['GET'],'/v1/leads'=>['GET','POST'],'/v1/estimates/calculate'=>['POST']];
   $id=null;$entity=null;
   if(preg_match('~^/v1/(leads|pricing/versions)/([1-9][0-9]{0,17})$~D',$path,$m)){$entity=$m[1];$id=(int)$m[2];$allowed=['GET'];}else{$allowed=$routes[$path]??null;}
   if($allowed===null)return [404,['error'=>'Not found']];
   if(!in_array($method,$allowed,true))return [405,['error'=>'Method not allowed']];
   if($method==='POST'&&strtolower(trim(explode(';',$contentType)[0]))!=='application/json')return [415,['error'=>'JSON required']];
   if($path==='/v1/auth/login'){
    $a=self::object($raw,['email','password']);$password=$a['password']??null;if(!is_string($password)||$password===''||strlen($password)>72||str_contains($password,"\0"))throw new InvalidArgumentException('Invalid password');return $this->auth->login(Auth::email($a['email']??null),$password);
   }
   $actor=$this->auth->actor($authorization);
   if(!$actor){$this->auth->audit(null,'authenticate','request',null,'denied');return [401,['error'=>'Authentication required']];}
   if(!in_array($actor['role'],['owner','staff','viewer'],true)||($method==='POST'&&$path==='/v1/leads'&&$actor['role']==='viewer')){
    $this->auth->audit((int)$actor['id'],'authorize','request',null,'denied');return [403,['error'=>'Forbidden']];
   }
   if($path==='/v1/auth/logout'){self::object($raw,[]);$this->auth->logout($actor);return [200,['success'=>true]];}
   if($path==='/v1/estimates/calculate'){
    $a=self::object($raw,['rooms','service','frequency','city','version','estimated_price']);
    return [200,Estimate::calculate($a)];
   }
   if($path==='/v1/me')return [200,['id'=>(int)$actor['id'],'role'=>$actor['role']]];
   if($path==='/v1/leads'&&$method==='POST'){
    $a=self::object($raw,['name','email','phone','city','service','message']);
    $city=self::text($a,'city',80);$service=self::text($a,'service',120);
    if(!in_array($city,['Manchester','Bedford','Goffstown','Hooksett','Auburn','Derry','Nashua','Salem','Other'],true)||!in_array($service,['Residential Cleaning','Deep Cleaning','Move In / Move Out','Commercial Cleaning'],true))throw new InvalidArgumentException('Invalid city or service');
    $fields=[self::text($a,'name',120),Auth::email($a['email']??null),self::text($a,'phone',40),$city,$service,self::text($a,'message',3000,false)];
    return Database::transaction($this->p,function()use($actor,$fields){$q=$this->p->prepare("INSERT INTO core.leads(name,email,phone,city,service,message) VALUES (?,?,?,?,?,?) RETURNING id");$q->execute($fields);$id=(int)$q->fetchColumn();$this->auth->audit((int)$actor['id'],'create','lead',$id,'success');return [201,['id'=>$id]];});
   }
   if($path==='/v1/leads'){
    if(array_diff(array_keys($query),['limit','offset']))throw new InvalidArgumentException('Unexpected query');
    $limit=$query['limit']??'25';$offset=$query['offset']??'0';
    if(!is_string($limit)||!is_string($offset)||!preg_match('/^[1-9][0-9]?$/D',$limit)||!preg_match('/^(0|[1-9][0-9]{0,4})$/D',$offset)||(int)$limit>50)throw new InvalidArgumentException('Invalid pagination');
    $q=$this->p->prepare('SELECT id,client_id,status,name,email,phone,city,service,message,created_at FROM core.leads ORDER BY id LIMIT ? OFFSET ?');$q->bindValue(1,(int)$limit,PDO::PARAM_INT);$q->bindValue(2,(int)$offset,PDO::PARAM_INT);$q->execute();return [200,['items'=>$q->fetchAll()]];
   }
   if($entity==='leads')$q=$this->p->prepare('SELECT id,client_id,status,name,email,phone,city,service,message,created_at FROM core.leads WHERE id=?');
   else $q=$this->p->prepare("SELECT id,version,config_json,checksum,status,published_at FROM core.pricing_versions WHERE id=? AND status='published'");
   $q->execute([$id]);$row=$q->fetch();if(!$row)return [404,['error'=>'Not found']];
   if($entity==='pricing/versions')$row['config_json']=json_decode($row['config_json'],true,16,JSON_THROW_ON_ERROR);
   return [200,$row];
  }catch(InvalidArgumentException|JsonException){return [400,['error'=>'Invalid request']];}
  catch(\PDOException $e){return match($e->getCode()){'23505'=>[409,['error'=>'Conflict']],'55P03','57014','40001','40P01'=>[503,['error'=>'Temporarily unavailable']],default=>[500,['error'=>'Internal error']]};}
  catch(Throwable){return [500,['error'=>'Internal error']];}
 }
}
