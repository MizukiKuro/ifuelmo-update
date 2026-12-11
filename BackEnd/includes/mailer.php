
<?php
// File: includes/mailer.php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/PHPMailer/src/Exception.php';
require_once __DIR__ . '/../vendor/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/PHPMailer/src/SMTP.php';

/**
 * Sends the 6-digit OTP for account verification.
 */
function sendOTPEmail($toEmail, $toName, $otpCode) {
    $mail = new PHPMailer(true);
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'jojie2k666@gmail.com'; // <--- YOUR GMAIL HERE
        $mail->Password   = 'zsjc uipd futz bfrp';  // <--- YOUR 16-CHAR APP PASSWORD HERE
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Recipients
        $mail->setFrom('jojie2k666@gmail.com', 'iFuelMo');
        $mail->addAddress($toEmail, $toName);

        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Your iFuelMo Verification Code';
        $mail->Body    = "
            <div style='font-family: Arial; padding: 20px; background: #f4f6f9;'>
                <h2 style='color: #22c55e;'>Welcome to iFuelMo!</h2>
                <p>Hi <b>{$toName}</b>,</p>
                <p>Your 6-digit verification code is:</p>
                <h1 style='background: #222738; color: #fff; padding: 10px 20px; display: inline-block; border-radius: 8px; letter-spacing: 5px;'>{$otpCode}</h1>
                <p>This code expires in 15 minutes.</p>
            </div>
        ";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mailer Error: {$mail->ErrorInfo}");
        return false;
    }
}

/**
 * Sends the password reset link.
 */
function sendResetEmail($toEmail, $toName, $resetLink) {
    $mail = new PHPMailer(true);
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'jojie2k666@gmail.com'; // <--- YOUR GMAIL HERE
        $mail->Password   = 'zsjc uipd futz bfrp';  // <--- YOUR 16-CHAR APP PASSWORD HERE
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Recipients
        $mail->setFrom('jojie2k666@gmail.com', 'iFuelMo');
        $mail->addAddress($toEmail, $toName);

        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Reset Your iFuelMo Password';
        $mail->Body    = "
            <div style='font-family: Arial; padding: 20px; background: #f4f6f9;'>
                <h2 style='color: #22c55e;'>Password Reset Request</h2>
                <p>Hi <b>{$toName}</b>,</p>
                <p>We received a request to reset your password. Click the button below to create a new one:</p>
                <a href='{$resetLink}' style='background: #22c55e; color: #000; padding: 12px 20px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block; margin: 15px 0;'>Reset Password</a>
                <p>This link expires in 1 hour. If you didn't request this, you can ignore this email.</p>
            </div>
        ";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mailer Error: {$mail->ErrorInfo}");
        return false;
    }
}



function sendEmailChangeOTP($toEmail, $otpCode) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'jojie2k666@gmail.com'; // <--- YOUR GMAIL
        $mail->Password   = 'zsjc uipd futz bfrp';  // <--- YOUR APP PASSWORD
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('jojie2k666@gmail.com', 'iFuelMo');
        $mail->addAddress($toEmail);

        $mail->isHTML(true);
        $mail->Subject = 'Confirm Your New iFuelMo Email';
        $mail->Body    = "
            <div style='font-family: Arial; padding: 20px; background: #f4f6f9;'>
                <h2 style='color: #22c55e;'>Email Change Request</h2>
                <p>You requested to change your iFuelMo email to this address. Your verification code is:</p>
                <h1 style='background: #222738; color: #fff; padding: 10px 20px; display: inline-block; border-radius: 8px; letter-spacing: 5px;'>{$otpCode}</h1>
                <p>If you did not request this, you can safely ignore this email.</p>
            </div>
        ";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mailer Error: {$mail->ErrorInfo}");
        return false;
    }
}
?>