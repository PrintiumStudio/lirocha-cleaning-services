<?php
declare(strict_types=1);

use LiRocha\Quote\QuoteEstimate;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__.'/../src/QuoteEstimate.php';

final class QuoteEstimateTest extends TestCase
{
    private const TYPE = 'application/x-www-form-urlencoded';
    private function valid(): array
    {
        return ['name'=>'QA Synthetic','phone'=>'6035550100','email'=>'customer@example.invalid',
            'city'=>'Manchester','service'=>'Residential Cleaning','message'=>'Existing notes',
            'estimate_version'=>'1','estimate_service'=>'residential','frequency'=>'onetime',
            'rooms'=>'[{"id":1,"type":"bedroom","size":"M","heavy":false,"position":0}]',
            'estimated_price'=>'120','estimated_time'=>'0h 25m'];
    }
    private function verify(array $p): array
    {
        return QuoteEstimate::verify($p,http_build_query($p),self::TYPE);
    }
    public function testCanonicalSummaryAndAcknowledgement(): void
    {
        $v=$this->verify($this->valid());
        self::assertTrue($v['estimate_verified']);
        self::assertSame(1,$v['estimate_version']);
        self::assertSame(120,$v['estimated_price']);
        self::assertSame('0h 25m',$v['estimated_time']);
        self::assertStringStartsWith("Existing notes\n\n--- Verified interactive estimate ---",$v['message']);
        self::assertStringContainsString('1× Bedroom (M)',$v['message']);
        self::assertStringContainsString('Estimated price: $120',$v['message']);
        self::assertStringContainsString('Final price confirmed after a quick walkthrough.',$v['message']);
    }
    public function testSharedVectors(): void
    {
        $vectors=json_decode(file_get_contents(__DIR__.'/../../frontend-v3/tests/estimator-vectors.json'),true,32,JSON_THROW_ON_ERROR);
        $map=['residential'=>'Residential Cleaning','deep'=>'Deep Cleaning','move'=>'Move In / Move Out','commercial'=>'Commercial Cleaning'];
        $count=0;
        foreach($vectors as $vector){
            $i=$vector['input'];$e=$vector['expected'];
            if(count($i['rooms'])===0)continue;
            $p=array_replace($this->valid(),['rooms'=>json_encode($i['rooms'],JSON_THROW_ON_ERROR),'estimate_service'=>$i['service'],'service'=>$map[$i['service']],
                'frequency'=>$i['frequency'],'city'=>$i['city'],'estimated_price'=>(string)$e['price'],'estimated_time'=>$e['time']]);
            $v=$this->verify($p);
            self::assertSame($e['price'],$v['estimated_price'],$vector['name']);
            self::assertSame($e['time'],$v['estimated_time'],$vector['name']);
            $count++;
        }
        self::assertSame(67,$count);
    }
    public static function invalid(): iterable
    {
        yield 'price tamper'=>[['estimated_price'=>'1']];
        yield 'time tamper'=>[['estimated_time'=>'0h 1m']];
        yield 'version'=>[['estimate_version'=>'2']];
        yield 'version alias'=>[['estimate_version'=>'01']];
        yield 'service mismatch'=>[['service'=>'Deep Cleaning']];
        yield 'service enum'=>[['estimate_service'=>'unknown']];
        yield 'frequency enum'=>[['frequency'=>'daily']];
        yield 'city enum'=>[['city'=>'Boston']];
        yield 'empty rooms'=>[['rooms'=>'[]']];
        yield 'object rooms'=>[['rooms'=>'{}']];
        yield 'malformed JSON'=>[['rooms'=>'[']];
        yield 'duplicate JSON key'=>[['rooms'=>'[{"id":1,"id":1,"type":"bedroom","size":"M","heavy":false,"position":0}]']];
        yield 'bad size'=>[['rooms'=>'[{"id":1,"type":"bedroom","size":"XL","heavy":false,"position":0}]']];
        yield 'bad type'=>[['rooms'=>'[{"id":1,"type":"garage","size":"M","heavy":false,"position":0}]']];
        yield 'nonboolean'=>[['rooms'=>'[{"id":1,"type":"bedroom","size":"M","heavy":"false","position":0}]']];
        yield 'bad id'=>[['rooms'=>'[{"id":0,"type":"bedroom","size":"M","heavy":false,"position":0}]']];
        yield 'bad position'=>[['rooms'=>'[{"id":1,"type":"bedroom","size":"M","heavy":false,"position":1}]']];
        yield 'duplicate id'=>[['rooms'=>'[{"id":1,"type":"bedroom","size":"M","heavy":false,"position":0},{"id":1,"type":"bedroom","size":"M","heavy":false,"position":1}]']];
        $rooms=[];for($i=0;$i<41;$i++)$rooms[]=['id'=>$i+1,'type'=>'bedroom','size'=>'M','heavy'=>false,'position'=>$i];
        yield '41 rooms'=>[['rooms'=>json_encode($rooms,JSON_THROW_ON_ERROR)]];
        yield 'extra field'=>[['rate'=>'0']];
        yield 'array price'=>[['estimated_price'=>['120']]];
        yield 'null byte'=>[['message'=>"notes\0"]];
        yield 'invalid UTF8'=>[['message'=>"\xff"]];
        yield 'raw CR email'=>[['email'=>"customer@example.invalid\r"]];
        yield 'raw LF name'=>[['name'=>"QA\nSynthetic"]];
        yield 'raw LF phone'=>[['phone'=>"603\n5550100"]];
        yield 'whitespace name'=>[['name'=>'  ']];
        yield 'spoofed summary'=>[['message'=>'--- Verified interactive estimate ---']];
        yield 'spoofed closing delimiter'=>[['message'=>'--- End estimate ---']];
    }
    #[DataProvider('invalid')]
    public function testMalformedInputRejected(array $patch): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->verify(array_replace($this->valid(),$patch));
    }
    public function testExactMessageLimit(): void
    {
        $p=$this->valid();$p['message']='';$block=$this->verify($p)['message'];
        $p['message']=str_repeat('x',3000-strlen($block)-2);
        self::assertSame(3000,strlen($this->verify($p)['message']));
        $this->expectException(LengthException::class);
        $p['message'].='x';$this->verify($p);
    }
    public function testByteLimitUtf8(): void
    {
        $p=$this->valid();$p['message']=str_repeat('é',1501);
        $this->expectException(LengthException::class);$this->verify($p);
    }
    public function testPartialAndAliasesRejected(): void
    {
        $p=$this->valid();unset($p['estimated_time']);
        self::assertTrue(QuoteEstimate::attempted($p,http_build_query($p)));
        self::assertTrue(QuoteEstimate::attempted([],'estimate.version=1'));
        self::assertTrue(QuoteEstimate::attempted([],'rooms%5B0%5D=x'));
        self::assertFalse(QuoteEstimate::attempted(['message'=>'rooms=1'],'message=rooms%3D1'));
        $this->expectException(InvalidArgumentException::class);$this->verify($p);
    }
    public static function ambiguous(): iterable
    {
        yield 'duplicate'=>['&estimated_price=120',self::TYPE];
        yield 'unknown'=>['&unexpected=1',self::TYPE];
        yield 'normalized alias'=>['&estimate.version=1',self::TYPE];
        yield 'array alias'=>['&rooms%5B0%5D=x',self::TYPE];
        yield 'malformed percent'=>['&message=%Q0',self::TYPE];
        yield 'wrong media'=>['','application/json'];
    }
    #[DataProvider('ambiguous')]
    public function testRawAmbiguity(string $suffix,string $type): void
    {
        $p=$this->valid();$this->expectException(InvalidArgumentException::class);
        QuoteEstimate::verify($p,http_build_query($p).$suffix,$type);
    }
    public function testRawBodyBoundary(): void
    {
        $p=$this->valid();$raw=http_build_query($p).'&message=';
        $raw.=str_repeat('x',16384-strlen($raw));
        self::assertSame(16384,strlen($raw));
        try{QuoteEstimate::verify($p,$raw,self::TYPE);self::fail('Duplicate accepted');}
        catch(InvalidArgumentException){self::assertTrue(true);}
        $this->expectException(LengthException::class);
        QuoteEstimate::verify($p,$raw.'x',self::TYPE);
    }
    public function testMissingPrivateAssetsFailClosed(): void
    {
        $p=$this->valid();$this->expectException(RuntimeException::class);
        QuoteEstimate::verify($p,http_build_query($p),self::TYPE,'/nonexistent-lirocha-estimate-lab');
    }
    public function testDisabledMarkerFailsClosed(): void
    {
        $dir=sys_get_temp_dir().'/lirocha-disabled-'.bin2hex(random_bytes(8));
        mkdir($dir,0700);mkdir($dir.'/src',0700);
        try {
            file_put_contents($dir.'/enabled',"DISABLED\n");
            copy('/opt/lirocha-estimate/estimator-config.json',$dir.'/estimator-config.json');
            copy('/opt/lirocha-estimate/src/Estimate.php',$dir.'/src/Estimate.php');
            $p=$this->valid();
            $this->expectException(RuntimeException::class);
            QuoteEstimate::verify($p,http_build_query($p),self::TYPE,$dir);
        } finally {
            @unlink($dir.'/enabled');@unlink($dir.'/estimator-config.json');@unlink($dir.'/src/Estimate.php');
            @rmdir($dir.'/src');@rmdir($dir);
        }
    }
    public function testPartialEndpointBeforeMailer(): void
    {
        // Existing CLI spy supplies POST but no raw body; structured attempt
        // must be rejected before constructing PHPMailer, never downgraded.
        $p=$this->valid();unset($p['estimated_time']);
        $command=[PHP_BINARY,__DIR__.'/fixtures/mailer-spy.php',base64_encode(json_encode($p,JSON_THROW_ON_ERROR))];
        $proc=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        self::assertIsResource($proc);fclose($pipes[0]);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);self::assertSame(0,proc_close($proc));
        self::assertFalse(json_decode($out,true,16,JSON_THROW_ON_ERROR)['success']);
        self::assertStringNotContainsString('MAILER_CONSTRUCTED',$err);
        self::assertStringNotContainsString('SEND_SPY',$err);
    }
}
