<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailBeforeMailerTest extends TestCase
{
    public static function cases(): iterable
    {
        $valid = 'customer@example.invalid';
        yield 'valid positive control' => [$valid, true];
        yield 'invalid' => ['not-an-email', false];
        yield 'leading CR' => ["\r".$valid, false];
        yield 'trailing CR' => [$valid."\r", false];
        yield 'leading LF' => ["\n".$valid, false];
        yield 'trailing LF' => [$valid."\n", false];
        yield 'trailing CRLF' => [$valid."\r\n", false];
        yield 'embedded CRLF' => [$valid."\r\nBcc: injected@example.invalid", false];
        yield 'array' => [[$valid], false];
    }

    #[DataProvider('cases')]
    public function testRawEmailBeforeMailer(string|array $email, bool $expected): void
    {
        $data = ['name'=>'QA Test', 'phone'=>'6035550100', 'email'=>$email,
            'city'=>'Manchester', 'service'=>'Deep Cleaning', 'message'=>'Isolated QA'];
        $command = [PHP_BINARY, __DIR__.'/fixtures/mailer-spy.php', base64_encode(json_encode($data, JSON_THROW_ON_ERROR))];
        $proc = proc_open($command, [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
        self::assertIsResource($proc);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($proc), $stderr);
        $actual = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([$expected,$expected,$expected,$expected], [
            $actual['success'], str_contains($stderr, 'MAILER_CONSTRUCTED'),
            str_contains($stderr, 'REPLY_TO_SPY'), str_contains($stderr, 'SEND_SPY')
        ], 'Raw email must be rejected before the mailer is constructed or used');
    }
}

