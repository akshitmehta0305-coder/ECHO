<?php

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../vendor/autoload.php';

/** Read Apache SetEnv values as well as normal process environment variables. */
function echo_mail_setting(string $name, string $default = ''): string
{
    $value = getenv($name);
    if ($value === false || $value === '') {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? $default;
    }
    return is_string($value) ? $value : $default;
}

function send_otp_email(string $toEmail, string $toName, string $otp): bool
{
    $username = trim(echo_mail_setting('ECHO_SMTP_USERNAME'));
    $password = echo_mail_setting('ECHO_SMTP_PASSWORD');
    if ($username === '' || $password === '' || !filter_var($username, FILTER_VALIDATE_EMAIL)) {
        error_log('ECHO mail is not configured. Set ECHO_SMTP_USERNAME and ECHO_SMTP_PASSWORD for Apache.');
        return false;
    }

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = trim(echo_mail_setting('ECHO_SMTP_HOST', 'smtp.gmail.com'));
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $password;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = max(1, min(65535, (int)echo_mail_setting('ECHO_SMTP_PORT', '587')));
        $mail->Timeout = 20;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($username, trim(echo_mail_setting('ECHO_SMTP_FROM_NAME', 'ECHO')));
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = 'ECHO Email Verification OTP';

        $mail->Body = '
            <h2>ECHO Email Verification</h2>
            <p>Your verification OTP is:</p>
            <h1>' . htmlspecialchars($otp, ENT_QUOTES, 'UTF-8') . '</h1>
            <p>This OTP is valid for 10 minutes.</p>
        ';

        $mail->AltBody =
            "Your ECHO verification OTP is: {$otp}. " .
            "It is valid for 10 minutes.";

        return $mail->send();

    } catch (Throwable $e) {

        error_log(
            'ECHO mail error: ' . $mail->ErrorInfo
        );

        error_log(
            'ECHO mail exception: ' . $e->getMessage()
        );

        return false;
    }
}
