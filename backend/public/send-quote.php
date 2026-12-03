<?php

use PHPMailer\PHPMailer\PHPMailer;

header('Content-Type: application/json; charset=utf-8');

require '/opt/lirocha-mail/vendor/autoload.php';

$config = require '/opt/lirocha-mail/smtp.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['success' => false]));
}

// Detect structured attempts without requiring private assets for ordinary quotes.
// Recognize PHP-normalized aliases and raw keys even if POST parsing discarded them.
$estimateKeys = ['estimate_version','estimate_service','frequency','rooms','estimated_price','estimated_time'];
$rawBody = file_get_contents('php://input', false, null, 0, 16385);
$rawBody = is_string($rawBody) ? $rawBody : '';
$estimateAttempt = false;
$keys = array_keys($_POST);
foreach (explode('&', $rawBody) as $pair) {
    $keys[] = urldecode(explode('=', $pair, 2)[0]);
}
foreach ($keys as $key) {
    if (!is_string($key)) continue;
    $normalized = str_replace(['.',' '], '_', explode("\0", explode('[', ltrim($key), 2)[0], 2)[0]);
    if (in_array($normalized, $estimateKeys, true)) { $estimateAttempt = true; break; }
}
$verified = null;
if ($estimateAttempt) {
    try {
        // Additional lab-only fail-closed guard: the structured feature cannot
        // use real mail credentials or a different SMTP destination.
        if (($config['host'] ?? null) !== 'mailpit' ||
            ($config['username'] ?? null) !== 'sender@example.invalid' ||
            ($config['to_email'] ?? null) !== 'quotes@example.invalid') {
            throw new \RuntimeException('Estimate unavailable');
        }
        $helper = '/opt/lirocha-estimate/QuoteEstimate.php';
        if (!is_file($helper) || !is_readable($helper)) throw new \RuntimeException('Estimate unavailable');
        require_once $helper;
        $verified = \LiRocha\Quote\QuoteEstimate::verify($_POST, $rawBody, $_SERVER['CONTENT_TYPE'] ?? '');
    } catch (\LengthException $e) {
        http_response_code(413);
        exit(json_encode(['success'=>false,'message'=>'Estimate request is too large.']));
    } catch (\InvalidArgumentException $e) {
        http_response_code(400);
        exit(json_encode(['success'=>false,'message'=>'Please review your estimate and try again.']));
    } catch (\Throwable $e) {
        http_response_code(503);
        exit(json_encode(['success'=>false,'message'=>'Estimate service is unavailable.']));
    }
}

function field($name, $limit) {
    $value = $_POST[$name] ?? '';
    return is_string($value)
        ? substr(trim($value), 0, $limit)
        : '';
}

$name = field('name', 120);
$phone = field('phone', 40);
// Inspect the complete raw value before trim() or substr() can remove CR/LF.
$rawEmail = $_POST['email'] ?? '';
$email = is_string($rawEmail) &&
    !str_contains($rawEmail, "\r") &&
    !str_contains($rawEmail, "\n")
    ? field('email', 254)
    : '';
$city = field('city', 80);
$service = field('service', 120);
$message = $verified === null ? field('message', 3000) : $verified['message'];

if (!$name || !$phone || !$city || !$service ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    exit(json_encode([
        'success' => false,
        'message' => 'Please complete all required fields.'
    ]));
}

try {
    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['username'];
    $mail->Password = $config['password'];
    $mail->SMTPSecure = $config['encryption'];
    $mail->Port = $config['port'];
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 15;

    $mail->setFrom(
        $config['username'],
        $config['from_name']
    );

    $mail->addAddress($config['to_email']);
    $mail->addReplyTo($email, $name);

    $mail->Subject = 'New Cleaning Quote Request';

    $mail->isHTML(false);

    $mail->Body =
        "NEW CLEANING QUOTE REQUEST\n\n" .
        "Name: $name\n" .
        "Phone: $phone\n" .
        "Email: $email\n" .
        "City: $city\n" .
        "Service: $service\n\n" .
        "Additional details:\n$message";

    $mail->send();

    $response = [
        'success' => true,
        'message' => 'Your quote request was sent successfully!'
    ];
    if ($verified !== null) {
        unset($verified['message']);
        $response += $verified;
    }
    echo json_encode($response);

} catch (\Throwable $e) {
    error_log($estimateAttempt ? 'LiRocha estimate SMTP error' : 'LiRocha SMTP error: ' . $e->getMessage());
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to send your request. Please call us.'
    ]);
}
