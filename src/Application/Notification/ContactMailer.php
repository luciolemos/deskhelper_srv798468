<?php

declare(strict_types=1);

namespace App\Application\Notification;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

final class ContactMailer
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function send(string $name, string $replyTo, string $subject, string $message): bool
    {
        $dsn = trim((string) ($_ENV['MAILER_DSN'] ?? ''));
        $from = trim((string) ($_ENV['MAIL_FROM'] ?? ''));
        $recipient = trim((string) ($_ENV['CONTACT_TO'] ?? ''));
        $appUrl = rtrim(trim((string) ($_ENV['APP_URL'] ?? '')), '/');

        if ($dsn === '' || $from === '' || $recipient === '') {
            $this->logger->error('Contact email is not configured.');
            return false;
        }

        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeReplyTo = htmlspecialchars($replyTo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeSubject = htmlspecialchars($subject, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $safeReplyUrl = htmlspecialchars(
            'mailto:' . rawurlencode($replyTo) . '?subject=' . rawurlencode('Re: ' . $subject),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
        $sentAt = date('d/m/Y \\à\\s H:i');
        $logoCell = '';
        if ($appUrl !== '') {
            $safeLogo = htmlspecialchars($appUrl . '/assets/img/om.png', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $logoCell = '<td style="padding-right:16px;vertical-align:middle"><img src="' . $safeLogo
                . '" width="50" height="69" alt="Escudo do 16º BI Mtz"'
                . ' style="display:block;width:50px;height:auto;border:0;border-radius:0"></td>';
        }

        $text = "16º BI Mtz\nSEÇÃO DE INFORMÁTICA\nSERVICE DESK INTERNO\n\n"
            . "NOVA MENSAGEM DE CONTATO\n\n"
            . "Você recebeu uma mensagem pelo formulário de contato do Deskhelper.\n\n"
            . "Nome: {$name}\nE-mail: {$replyTo}\nAssunto: {$subject}\n"
            . "Enviada em {$sentAt}.\n\n"
            . "MENSAGEM:\n{$message}\n\n"
            . "Para responder a {$name}, utilize a opção Responder no seu aplicativo de e-mail.\n"
            . "A resposta será direcionada para {$replyTo}.\n\n"
            . "Deskhelper\n16º Batalhão de Infantaria Motorizado";

        $html = <<<HTML
<!doctype html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f3f6ef;font-family:Arial,sans-serif;color:#26351f">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f6ef;padding:28px 12px"><tr><td align="center">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;table-layout:fixed;background:#fff;border:1px solid #dde4d7;border-radius:18px;overflow:hidden">
<tr><td style="padding:24px 28px;background:#344827;color:#fff"><table role="presentation" cellspacing="0" cellpadding="0"><tr>
{$logoCell}
<td style="vertical-align:middle"><strong style="display:block;font-size:18px;line-height:1.2">16º BI Mtz</strong><span style="display:block;margin-top:3px;font-size:12px;line-height:1.3;letter-spacing:.06em;text-transform:uppercase;color:#eef4e9">Seção de Informática</span><span style="display:block;margin-top:2px;font-size:11px;line-height:1.3;letter-spacing:.08em;text-transform:uppercase;color:#cbd8c4">Service Desk Interno</span></td>
</tr></table></td></tr>
<tr><td style="padding:30px 28px 24px;word-wrap:break-word;overflow-wrap:anywhere">
<h1 style="margin:0 0 18px;font-size:24px;line-height:1.2;color:#26351f">Nova mensagem de contato</h1>
<p style="margin:0 0 22px;font-size:15px;line-height:1.6;color:#52604d">Você recebeu uma mensagem pelo formulário de contato do Deskhelper.</p>
<div style="padding:16px;border:1px solid #dde4d7;border-radius:12px;background:#f7f9f4;font-size:14px;line-height:1.6">
<p style="margin:0 0 8px"><strong>Nome:</strong> {$safeName}</p>
<p style="margin:0 0 8px"><strong>E-mail:</strong> {$safeReplyTo}</p>
<p style="margin:0"><strong>Assunto:</strong> {$safeSubject}</p>
</div>
<h2 style="margin:24px 0 12px;font-size:16px;line-height:1.4;color:#26351f">Mensagem</h2>
<div style="padding:16px;border-left:4px solid #a56f11;border-radius:0 10px 10px 0;background:#f6f3e9;font-size:15px;line-height:1.7;color:#3d4936">{$safeMessage}</div>
<p style="margin:24px 0 16px"><a href="{$safeReplyUrl}" style="display:inline-block;padding:13px 20px;border-radius:10px;background:#a56f11;color:#fff;text-decoration:none;font-weight:bold">Responder ao contato</a></p>
<p style="margin:0 0 18px;font-size:13px;line-height:1.55;color:#6b7567">Você também pode utilizar a opção <strong>Responder</strong> no seu aplicativo de e-mail. A resposta será direcionada para <strong>{$safeReplyTo}</strong>.</p>
<p style="margin:0;font-size:12px;line-height:1.55;color:#788274">Mensagem enviada em <strong>{$sentAt}</strong>.</p>
</td></tr>
<tr><td style="padding:18px 28px 24px;font-size:12px;line-height:1.5;color:#788274;border-top:1px solid #edf0e9">Mensagem automática do Deskhelper · 16º Batalhão de Infantaria Motorizado</td></tr>
</table></td></tr></table>
</body></html>
HTML;

        try {
            $email = (new Email())
                ->from($from)
                ->to($recipient)
                ->replyTo(new Address($replyTo, $name))
                ->subject('[Deskhelper] ' . $subject)
                ->text($text)
                ->html($html);

            (new Mailer(Transport::fromDsn($dsn)))->send($email);
            return true;
        } catch (Throwable $exception) {
            $this->logger->error('Contact email delivery failed.', ['exception' => $exception->getMessage()]);
            return false;
        }
    }
}
