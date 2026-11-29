<?php
declare(strict_types=1);

namespace PHPMailer\PHPMailer {
    // Defined before the actual endpoint loads Composer. Never performs network I/O.
    final class PHPMailer {
        public $Host, $SMTPAuth, $Username, $Password, $SMTPSecure, $Port, $CharSet, $Timeout, $Subject, $Body;
        public function __construct(bool $exceptions = false) { fwrite(STDERR, "MAILER_CONSTRUCTED\n"); }
        public function __call(string $name, array $args): void {
            if ($name === 'addReplyTo') { fwrite(STDERR, "REPLY_TO_SPY\n"); }
            if ($name === 'send') { fwrite(STDERR, "SEND_SPY\n"); }
        }
    }
}
namespace {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = json_decode(base64_decode($argv[1], true), true, 512, JSON_THROW_ON_ERROR);
    require dirname(__DIR__, 2) . '/public/send-quote.php';
}

