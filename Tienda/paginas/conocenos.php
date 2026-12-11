<?php
/*
  CONÓCENOS (index.php?p=conocenos): formulario de contacto y mapa.
  Al enviar el formulario (validado en el servidor):
    1. La consulta se GUARDA en la tabla consultas (el administrador la ve en Administración > Mensajes).
    2. Si el correo está configurado (config-correo.php), llega un correo a la tienda (CORREO_DESTINO);
       al pulsar "Responder" se contesta directamente a quien lo escribió. Y quien lo escribió
       (el remitente) recibe una copia como confirmación.
    3. Se va a la página "Mensaje enviado".
  Los correos se envían con Gmail: ver config-correo.ejemplo.php y el apartado 11 de funciones.php.
*/
$error_envio = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Se quitan los saltos de línea para que no se puedan colar cabeceras en el correo
    $nombre      = trim(str_replace(["\r", "\n"], ' ', $_POST['nombre'] ?? ''));
    $apellidos   = trim(str_replace(["\r", "\n"], ' ', $_POST['apellidos'] ?? ''));
    $telefono    = trim(str_replace(["\r", "\n"], ' ', $_POST['phone'] ?? ''));
    $correo      = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $comentarios = trim($_POST['comentarios'] ?? '');

    if ($nombre === '' || $apellidos === '' || $telefono === '' || !$correo) {
        $error_envio = 'Revisa los datos: todos los campos con * son obligatorios y el correo electrónico debe ser válido.';
    } elseif (mb_strlen($nombre) > 40 || mb_strlen($apellidos) > 80 || mb_strlen($telefono) > 30 || mb_strlen($correo) > 100 || mb_strlen($comentarios) > 2000) {
        $error_envio = 'Algún campo es demasiado largo.';
    } elseif (!preg_match('/^\+?[0-9 ]{9,15}$/', $telefono)) {
        $error_envio = 'El teléfono solo puede tener números (y un + al principio), entre 9 y 15 cifras.';
    } elseif (time() - ($_SESSION['ultimo_mensaje'] ?? 0) < 60) {
        // Máximo un mensaje por minuto: así nadie puede usar la tienda para mandar mensajes en masa
        $error_envio = 'Acabas de enviarnos un mensaje. Espera un minuto antes de enviar otro.';
    } else {
        // 1. Se guarda la consulta
        ejecutar("INSERT INTO consultas (nombre, apellidos, telefono, email, comentarios) VALUES (?, ?, ?, ?, ?)",
                 [$nombre, $apellidos, $telefono, $correo, $comentarios]);
        $_SESSION['ultimo_mensaje'] = time();
        $_SESSION['copia_enviada'] = false;

        // 2. Correos (solo si hay cuenta de Gmail configurada)
        if (correo_configurado()) {
            $datos = "Nombre: $nombre $apellidos\nTeléfono: $telefono\nCorreo: $correo\n\nComentarios:\n$comentarios\n";
            // A la tienda. "Responder" contesta a quien escribió.
            $enviado = enviar_correo(CORREO_DESTINO, "Nuevo mensaje de $nombre $apellidos (Tio Pepe)",
                                     "Mensaje recibido desde el formulario de Conócenos:\n\n" . $datos, $correo);
            // Copia para el remitente
            if ($enviado) {
                $_SESSION['copia_enviada'] = enviar_correo($correo, 'Hemos recibido tu mensaje - Tio Pepe',
                    "Hola, $nombre:\n\nGracias por escribirnos. Hemos recibido tu mensaje y te responderemos lo antes posible.\n\n"
                    . "Esta es una copia de lo que nos has enviado:\n\n" . $datos . "\nUn saludo,\nEl equipo de Tio Pepe");
            }
        }
        header('Location: index.php?p=solicitud-recibida');
        exit;
    }
}

mostrar_migas_de_pan([
    'Inicio' => 'index.php',
    'Conócenos' => null,
]);
?>
    <!-- Contact Start -->
    <div class="container-fluid">
        <h2 class="section-title position-relative text-uppercase mx-xl-5 mb-4"><span class="bg-secondary pr-3">Contacta con nosotros</span></h2>
        <div class="row px-xl-5">
            <div class="col-lg-7 mb-5">
                <div class="contact-form bg-light p-30">
                    <?php if ($error_envio): ?>
                        <div class="alert alert-danger"><?= escapar_html($error_envio) ?></div>
                    <?php endif; ?>
                    <form action="index.php?p=conocenos" method="post">
                        <div class="form-row">
                            <!-- input NOMBRE -->
                            <div class="form-group col-md-6">
                                <input type="text" class="form-control" name="nombre" maxlength="40" placeholder="Nombre *" required value="<?= escapar_html($_POST['nombre'] ?? '') ?>">
                            </div>
                            <!-- input APELLIDOS -->
                            <div class="form-group col-md-6">
                                <input type="text" class="form-control" name="apellidos" maxlength="80" placeholder="Apellidos *" required value="<?= escapar_html($_POST['apellidos'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="form-row">
                            <!-- input TELÉFONO -->
                            <div class="form-group col-md-6">
                                <input type="tel" class="form-control" name="phone" maxlength="30" placeholder="Teléfono *" required value="<?= escapar_html($_POST['phone'] ?? '') ?>">
                            </div>
                            <!-- input CORREO ELECTRÓNICO -->
                            <div class="form-group col-md-6">
                                <input type="email" class="form-control" name="email" maxlength="100" placeholder="Correo electrónico *" required value="<?= escapar_html($_POST['email'] ?? '') ?>">
                            </div>
                        </div>
                        <!-- textarea COMENTARIOS -->
                        <div class="form-group">
                            <textarea class="form-control" name="comentarios" rows="8" placeholder="Indica aquí tus comentarios." maxlength="2000"><?= escapar_html($_POST['comentarios'] ?? '') ?></textarea>
                        </div>
                        <!-- botones de ENVIAR & RESTABLECER -->
                        <div>
                            <button class="btn btn-primary py-2 px-4" type="submit" title="Enviar">
                                <i class="fa fa-paper-plane mr-1"></i> Enviar
                            </button>
                            <button class="btn btn-outline-dark py-2 px-4 ml-2" type="reset" title="Restablecer">
                                <i class="fa fa-eraser mr-1"></i> Restablecer
                            </button>
                        </div>
                        <!-- Letra pequeña -->
                        <p class="small mt-3 mb-0">
                            Al enviar tu consulta, aceptas nuestras Condiciones de uso.
                            <a href="index.php" class="text-primary">¿No lo tienes claro? <b>Volver a Inicio</b></a>.
                        </p>
                    </form>
                </div>
            </div>
            <div class="col-lg-5 mb-5">
                <div class="bg-light p-30 mb-30">
                    <iframe style="width: 100%; height: 250px; border: 0;"
                    src="https://www.google.com/maps?q=Madrid&output=embed"
                    allowfullscreen="" aria-hidden="false" tabindex="0" title="Mapa"></iframe>
                </div>
                <div class="bg-light p-30 mb-3">
                    <h5 class="mb-3">TIO PEPE</h5>
                    <p class="mb-2"><i class="fa fa-map-marker-alt text-primary mr-3"></i>Calle Ejemplo 123, Madrid</p>
                    <p class="mb-2"><i class="fa fa-envelope text-primary mr-3"></i>info@tiendatiopepe.es</p>
                    <p class="mb-2"><i class="fa fa-phone-alt text-primary mr-3"></i>+012 345 67890</p>
                </div>
            </div>
        </div>
    </div>
    <!-- Contact End -->
