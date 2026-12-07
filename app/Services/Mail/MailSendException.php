<?php

namespace App\Services\Mail;

use RuntimeException;

/**
 * Error de dominio al enviar / validar un correo desde «Gestión de correos».
 * El mensaje siempre va en español y se puede mostrar tal cual al usuario.
 */
class MailSendException extends RuntimeException
{
}
