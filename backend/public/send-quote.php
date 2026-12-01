<?php

use PHPMailer\PHPMailer\PHPMailer;

header('Content-Type: application/json; charset=utf-8');

require '/opt/lirocha-mail/vendor/autoload.php';

$config = require '/opt/lirocha-mail/smtp.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['success' => false]));
}

function field($name, $limit) {
    $value = $_POST[$name] ?? '';
    return is_string($value)
        ? substr(trim($value), 0, $limit)
        : '';
}

// Validate the complete raw header inputs before trim or truncation.
// Do not silently turn an invalid or overlength address into another mailbox.
$rawName = $_POST['name'] ?? '';
$name = is_string($rawName) && preg_match('/[\x00-\x1f\x7f]/', $rawName) === 0
    ? field('name', 120)
    : '';
$phone = field('phone', 40);
$rawEmail = $_POST['email'] ?? '';
$email = is_string($rawEmail) && preg_match('/[\x00-\x1f\x7f]/', $rawEmail) === 0
    ? trim($rawEmail)
    : '';
if (strlen($email) > 254) {
    $email = '';
}
$city = field('city', 80);
$service = field('service', 120);
$message = field('message', 3000);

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

    echo json_encode([
        'success' => true,
        'message' => 'Your quote request was sent successfully!'
    ]);

} catch (\Throwable $e) {
    // SMTP exceptions may contain addresses or server details. Keep logs generic.
    error_log('LiRocha SMTP error: quote delivery failed');
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to send your request. Please call us.'
    ]);
}
