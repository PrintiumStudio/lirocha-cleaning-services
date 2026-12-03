<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class EstimateQuoteHttpTest extends TestCase
{
    private const BASE='https://nginx';
    private const MAIL='http://mailpit:8025/api/v1';
    /** @return array{int,string} */
    private function http(string $url,?string $raw=null): array
    {
        $ch=curl_init($url);if($ch===false)throw new RuntimeException('curl initialization failed');
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>35,
            CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_SSL_VERIFYHOST=>0,CURLOPT_FOLLOWLOCATION=>false]);
        if($raw!==null){curl_setopt($ch,CURLOPT_POST,true);curl_setopt($ch,CURLOPT_POSTFIELDS,$raw);
            curl_setopt($ch,CURLOPT_HTTPHEADER,['Content-Type: application/x-www-form-urlencoded']);}
        $body=curl_exec($ch);self::assertIsString($body,curl_error($ch));
        return [curl_getinfo($ch,CURLINFO_RESPONSE_CODE),$body];
    }
    private function mailbox(): array
    {
        [$code,$body]=$this->http(self::MAIL.'/messages');self::assertSame(200,$code);
        return json_decode($body,true,32,JSON_THROW_ON_ERROR);
    }
    private function valid(): array
    {
        return ['name'=>'QA Synthetic','phone'=>'6035550100','email'=>'customer@example.invalid',
            'city'=>'Manchester','service'=>'Deep Cleaning','message'=>'Existing notes',
            'estimate_version'=>'1','estimate_service'=>'deep','frequency'=>'weekly',
            'rooms'=>'[{"id":1,"type":"bedroom","size":"M","heavy":false,"position":0}]',
            'estimated_price'=>'120','estimated_time'=>'0h 38m'];
    }
    public function testVerifiedEstimateReachesMailpit(): void
    {
        sleep(13);$before=$this->mailbox()['total'];
        [$code,$body]=$this->http(self::BASE.'/send-quote.php',http_build_query($this->valid()));
        self::assertSame(200,$code);$r=json_decode($body,true,16,JSON_THROW_ON_ERROR);
        self::assertSame(true,$r['success']);self::assertSame(true,$r['estimate_verified']);self::assertSame(1,$r['estimate_version']);
        self::assertSame(120,$r['estimated_price']);self::assertSame('0h 38m',$r['estimated_time']);
        $mail=$this->mailbox();self::assertSame($before+1,$mail['total']);$last=$mail['messages'][0];
        self::assertSame('quotes@example.invalid',$last['To'][0]['Address']);
        [$status,$detail]=$this->http(self::MAIL.'/message/'.rawurlencode($last['ID']));self::assertSame(200,$status);
        $m=json_decode($detail,true,32,JSON_THROW_ON_ERROR);
        self::assertSame('customer@example.invalid',$m['ReplyTo'][0]['Address']);
        $text=$m['Text'];self::assertIsString($text);
        self::assertStringContainsString('Existing notes',$text);
        self::assertStringContainsString('Deep · Weekly · Manchester',$text);
        self::assertStringContainsString('1× Bedroom (M)',$text);
        self::assertStringContainsString('Estimated time on site: 0h 38m',$text);
        self::assertStringContainsString('Estimated price: $120',$text);
        self::assertStringContainsString('Final price confirmed after a quick walkthrough.',$text);
        self::assertSame(1,substr_count($text,'--- Verified interactive estimate ---'));
    }
    public static function invalid(): iterable
    {
        yield 'price'=>[['estimated_price'=>'1'],'',400];
        yield 'time'=>[['estimated_time'=>'0h 1m'],'',400];
        yield 'partial'=>[['estimated_time'=>null],'',400];
        yield 'duplicate'=>[[],'&estimated_price=120',400];
        yield 'alias'=>[[],'&estimate.version=1',400];
        yield 'array'=>[[],'&rooms%5B0%5D=x',400];
        yield 'invalid JSON'=>[['rooms'=>'['],'',400];
        yield 'spoof'=>[['message'=>'--- Verified interactive estimate ---'],'',400];
        yield 'oversize message'=>[['message'=>str_repeat('x',3001)],'',413];
        yield 'oversize body'=>[['message'=>str_repeat('x',17000)],'',413];
        yield 'raw email'=>[['email'=>"customer@example.invalid\r\n"],'',400];
    }
    #[DataProvider('invalid')]
    public function testInvalidNoMail(array $patch,string $suffix,int $expected): void
    {
        sleep(13);$before=$this->mailbox()['total'];$p=array_replace($this->valid(),$patch);
        foreach($p as $key=>$v)if($v===null)unset($p[$key]);
        [$code,$body]=$this->http(self::BASE.'/send-quote.php',http_build_query($p).$suffix);
        self::assertSame($expected,$code);self::assertSame($before,$this->mailbox()['total']);
        if($code!==413||str_starts_with($body,'{'))self::assertFalse(json_decode($body,true,16,JSON_THROW_ON_ERROR)['success']);
    }
    public function testPrivateAssetsNotPublic(): void
    {
        foreach(['/opt/lirocha-estimate/estimator-config.json','/estimator-config.json','/QuoteEstimate.php','/src/Estimate.php','/enabled'] as $path){
            [$code]=$this->http(self::BASE.$path);self::assertSame(404,$code);
        }
    }
}
