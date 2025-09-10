<?php

class Mailer {
    /**
     * A simple static function to send an email.
     * This is designed to be a globally accessible helper.
     *
     * @param string $to The recipient's email address.
     * @param string $subject The subject of the email.
     * @param string $body The body of the email (HTML).
     * @return bool True on success, false on failure.
     */
    public static function send($to, $subject, $body) {
        // Get mail configuration from .env file, with sensible defaults
        $fromAddress = $_ENV['MAIL_FROM_ADDRESS'] ?? 'no-reply@iotmax.com';
        $fromName = $_ENV['MAIL_FROM_NAME'] ?? 'IoTMax';

        $headers = "From: {$fromName} <{$fromAddress}>\r\n";
        $headers .= "Reply-To: {$fromAddress}\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion();

        // For development, we log emails to a file instead of sending them.
        // This avoids errors if a mail server isn't configured locally.
        $logMessage = "---- EMAIL SENT ----\n";
        $logMessage .= "To: {$to}\n";
        $logMessage .= "Subject: {$subject}\n";
        $logMessage .= "Body: {$body}\n";
        $logMessage .= "--------------------\n";

        file_put_contents('email_log.log', $logMessage, FILE_APPEND);

        // In a production environment, you would uncomment the line below
        // and use a more robust email library like PHPMailer or Symfony Mailer.
        // return mail($to, $subject, $body, $headers);
        
        return true; // Assume success for local development
    }
}
