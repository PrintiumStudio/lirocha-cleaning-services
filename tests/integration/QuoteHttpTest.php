<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class QuoteHttpTest extends TestCase
{
    private const BASE = 'https://nginx';
    private const MAIL = 'http://mailpit:8025/api/v1/messages';

    /** @return array{int,string} */
    private function http(string $url, ?array $data = null): array
    {
        $ch = curl_init($url);
        if ($ch === false) { throw new RuntimeException('curl initialization failed'); }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            // Fixed container hostname and disposable self-signed TLS ONLY.
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        }
        $body = curl_exec($ch);
        self::assertIsString($body, curl_error($ch));
        return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $body];
    }

    private function mailbox(): array
    {
        [$code, $body] = $this->http(self::MAIL);
        self::assertSame(200, $code);
        $json = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('total', $json);
        self::assertArrayHasKey('messages', $json);
        return $json;
    }

    private function valid(): array
    {
        return [
            'name'=>'QA Test', 'phone'=>'6035550100', 'email'=>'customer@example.invalid',
            'city'=>'Manchester', 'service'=>'Deep Cleaning', 'message'=>'Isolated quote QA only',
        ];
    }

    public function testValidRequestReachesMailpit(): void
    {
        $before = $this->mailbox()['total'];
        [$code, $body] = $this->http(self::BASE.'/send-quote.php', $this->valid());
        self::assertSame(200, $code);
        self::assertTrue(json_decode($body, true, 512, JSON_THROW_ON_ERROR)['success']);
        $mail = $this->mailbox();
        self::assertSame($before + 1, $mail['total']);
        self::assertSame('quotes@example.invalid', $mail['messages'][0]['To'][0]['Address']);
    }

    public static function invalidCases(): iterable
    {
        yield 'invalid email' => [['email'=>'not-an-email']];
        yield 'trailing CR' => [['email'=>"customer@example.invalid\r"]];
        yield 'leading LF' => [['email'=>"\ncustomer@example.invalid"]];
        yield 'embedded CRLF' => [['email'=>"customer@example.invalid\r\nBcc: injected@example.invalid"]];
        yield 'trailing LF' => [['email'=>"customer@example.invalid\n"]];
        yield 'leading CR' => [['email'=>"\rcustomer@example.invalid"]];
        yield 'trailing CRLF' => [['email'=>"customer@example.invalid\r\n"]];
        $maxLength = str_repeat('a',64).'@'.str_repeat('b',63).'.'.str_repeat('c',63).'.'.str_repeat('d',61);
        yield 'CR beyond truncation boundary' => [['email'=>$maxLength."\rX"]];
        yield 'LF beyond truncation boundary' => [['email'=>$maxLength."\nX"]];
        yield 'array' => [['email'=>['customer@example.invalid']]];
        yield 'missing name' => [['name'=>'']];
        yield 'missing phone' => [['phone'=>'']];
        yield 'missing city' => [['city'=>'']];
        yield 'missing service' => [['service'=>'']];
        yield 'oversize' => [['message'=>str_repeat('x',17000)]];
    }

    #[DataProvider('invalidCases')]
    public function testInvalidRequestDoesNotSend(array $patch): void
    {
        // Preserve production-equivalent rate limit even across failed assertions.
        sleep(13);
        $before = $this->mailbox()['total'];
        [$code, $body] = $this->http(self::BASE.'/send-quote.php', array_replace($this->valid(), $patch));
        self::assertSame($before, $this->mailbox()['total'], 'Invalid request caused mail delivery');
        if (isset($patch['message'])) {
            self::assertSame(413, $code);
        } else {
            self::assertContains($code, [400,422]);
            self::assertFalse(json_decode($body,true,512,JSON_THROW_ON_ERROR)['success']);
        }
    }

    public function testGetDoesNotSend(): void
    {
        sleep(13);
        $before=$this->mailbox()['total'];
        [$code]=$this->http(self::BASE.'/send-quote.php');
        self::assertSame(405,$code);
        self::assertSame($before,$this->mailbox()['total']);
    }
}
