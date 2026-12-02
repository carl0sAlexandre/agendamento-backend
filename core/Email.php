<?php

namespace core;

use PHPMailer\PHPMailer\PHPMailer;

class Email
{
    public static function configurado(): bool
    {
        return (bool) Env::get('MAIL_HOST') && (bool) Env::get('MAIL_FROM');
    }

    public static function enviar(string $para, string $nome, string $assunto, string $html, string $texto): void
    {
        if (!self::configurado()) {
            throw new \RuntimeException('Envio de e-mail não configurado (MAIL_HOST e MAIL_FROM no .env)');
        }
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = Env::get('MAIL_HOST');
        $mail->Port = (int) Env::get('MAIL_PORT', 587);
        $usuario = Env::get('MAIL_USER');
        if ($usuario) {
            $mail->SMTPAuth = true;
            $mail->Username = $usuario;
            $mail->Password = (string) Env::get('MAIL_PASSWORD', '');
        }
        $seguranca = strtolower((string) Env::get('MAIL_ENCRYPTION', 'tls'));
        if ($seguranca === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($seguranca === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }
        $mail->Timeout = 15;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom(Env::get('MAIL_FROM'), Env::get('MAIL_FROM_NAME', 'Agenda Local'));
        $mail->addAddress($para, $nome);
        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body = $html;
        $mail->AltBody = $texto;
        $mail->send();
    }
}
