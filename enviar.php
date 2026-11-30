<?php
/* CABMA Asturias: envío del formulario de contacto.
   La web no enseña el correo de la empresa: el formulario manda aquí la consulta y este script la reenvía
   al buzón. El correo va codificado para que no aparezca como texto en ningún archivo publicado.
   Responde en JSON: {"ok": true} o {"ok": false, "error": "..."}.
   Necesita PHP con mail() (el hosting de IONOS lo trae). */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function responder($ok, $codigo = 200, $error = '') {
    http_response_code($codigo);
    echo json_encode($ok ? array('ok' => true) : array('ok' => false, 'error' => $error));
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') responder(false, 405, 'metodo');

/* solo desde la propia web */
$origen = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));   // sin el puerto
if ($origen !== '' && parse_url($origen, PHP_URL_HOST) !== $host) responder(false, 403, 'origen');

/* buzón de destino (base64 de la dirección) */
$destino = base64_decode('cHVlcnRhc0BjYWJtYWFzdHVyaWFzLmVz');

function campo($n, $max) {
    $v = trim((string)($_POST[$n] ?? ''));
    return function_exists('mb_substr') ? mb_substr($v, 0, $max, 'UTF-8') : substr($v, 0, $max);
}
function linea($v) { return trim(preg_replace('/[\r\n\t]+/', ' ', $v)); }   // sin saltos: nada de cabeceras inyectadas

/* robots: campo trampa relleno o envío en menos de 3 segundos. Se les dice que sí y no se manda nada */
if (campo('web', 200) !== '') responder(true);
$t = (int)campo('t', 20);
if ($t > 0 && (time() * 1000 - $t) < 3000) responder(true);

$nombre = linea(campo('nombre', 200));
$email = linea(campo('email', 200));
$telefono = linea(campo('telefono', 40));
$asunto = linea(campo('asunto', 200));
$consulta = campo('consulta', 4000);
$privacidad = campo('privacidad', 10);

if ($nombre === '' || $asunto === '' || $consulta === '' || $privacidad === '') responder(false, 400, 'faltan');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) responder(false, 400, 'email');

/* como mucho 5 consultas por hora desde la misma dirección */
$ip = $_SERVER['REMOTE_ADDR'] ?? 'x';
$marca = sys_get_temp_dir() . '/cabma-form-' . md5($ip);
$antes = array();
if (is_file($marca)) $antes = array_filter(array_map('intval', explode(',', (string)@file_get_contents($marca))), function ($s) { return $s > time() - 3600; });
if (count($antes) >= 5) responder(false, 429, 'muchas');
$antes[] = time();
@file_put_contents($marca, implode(',', $antes));

$cuerpo = "Consulta enviada desde el formulario de la web\n\n"
    . "Nombre: $nombre\n"
    . "Correo: $email\n"
    . "Teléfono: " . ($telefono !== '' ? $telefono : '-') . "\n"
    . "Asunto: $asunto\n\n"
    . $consulta . "\n";

$cabeceras = array(
    'From: =?UTF-8?B?' . base64_encode('Web CABMA Asturias') . '?= <' . $destino . '>',
    'Reply-To: ' . $email,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
);
$titulo = '=?UTF-8?B?' . base64_encode('[Web] ' . $asunto) . '?=';

if (@mail($destino, $titulo, $cuerpo, implode("\r\n", $cabeceras), '-f' . $destino)) responder(true);
responder(false, 500, 'envio');
